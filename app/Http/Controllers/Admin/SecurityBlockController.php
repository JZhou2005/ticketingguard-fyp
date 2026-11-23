<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Admin\Concerns\RespondsToAdminRequests;
use App\Models\AccessRecoveryRequest;
use App\Models\AdminAlert;
use App\Models\RequestLog;
use App\Models\SecurityAllowlistEntry;
use App\Models\SecurityBlock;
use App\Models\SecurityDevice;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\AdminBlockEvidence;
use App\Services\AdminBlockVersion;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SecurityBlockController extends Controller
{
    use RespondsToAdminRequests;

    public function show(SecurityBlock $securityBlock, AdminBlockEvidence $evidence): View
    {
        $ip = $securityBlock->scope === 'device'
            ? $securityBlock->device?->last_ip_address
            : RequestLog::query()->where('user_id', $securityBlock->user_id)->latest()->value('ip_address');

        return view('admin.block-detail', [
            'ipBlock' => null,
            'subjectBlock' => $securityBlock,
            'ip' => $ip,
            'evidence' => $ip ? $evidence->forIp($ip) : null,
        ]);
    }

    public function destroy(Request $request, SecurityBlock $securityBlock): JsonResponse|RedirectResponse
    {
        $note = $this->note($request);
        AdminBlockVersion::requireFresh($request, $securityBlock);
        $subject = $securityBlock->scope === 'device' ? 'security_device_id' : 'user_id';
        $subjectId = $securityBlock->scope === 'device' ? $securityBlock->security_device_id : $securityBlock->user_id;
        $securityBlock->update([
            'released_at' => now(), 'admin_note' => $note,
            'event_reset_id' => SecurityEvent::query()->where($subject, $subjectId)->max('id'),
            'request_reset_id' => RequestLog::query()->where($subject, $subjectId)->max('id'),
        ]);
        AdminAlert::query()->where('security_block_id', $securityBlock->id)
            ->whereNull('resolved_at')->update(['resolved_at' => now()]);
        AccessRecoveryRequest::query()->where('security_block_id', $securityBlock->id)
            ->whereNull('resolved_at')->update(['reviewed_at' => now(), 'resolved_at' => now()]);
        AuditLogger::record('security_block_removed', 'medium', 'Administrator restored access for a device or account.', [
            'security_block_id' => $securityBlock->id,
            'scope' => $securityBlock->scope,
            'admin_note' => $note,
        ], $request);
        return $this->adminSaved($request, 'This block was removed. Other device, account, or IP blocks remain in force.', [
            'state' => 'released', 'version' => AdminBlockVersion::of($securityBlock->fresh()),
        ]);
    }

    public function extend(Request $request, SecurityBlock $securityBlock): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        AdminBlockVersion::requireFresh($request, $securityBlock);
        $base = $securityBlock->blocked_until->isFuture() ? $securityBlock->blocked_until : now();
        $securityBlock->update([
            'blocked_until' => $base->copy()->addMinutes((int) $data['duration_minutes']),
            'released_at' => null,
            'admin_note' => $data['note'],
        ]);
        AuditLogger::record('security_block_extended', 'high', 'Administrator extended a device or account block.', [
            'security_block_id' => $securityBlock->id,
            'duration_minutes' => $data['duration_minutes'],
            'admin_note' => $data['note'],
        ], $request);
        return $this->adminSaved($request, 'Block extended.', [
            'state' => 'active', 'ends_at' => $securityBlock->blocked_until->format('d M Y H:i:s'),
            'version' => AdminBlockVersion::of($securityBlock->fresh()),
        ]);
    }

    public function blockAccount(Request $request, User $user): JsonResponse|RedirectResponse
    {
        abort_if($user->isAdmin(), 422, 'Administrator accounts cannot be blocked here.');
        return $this->createManualBlock($request, 'account', null, $user->id);
    }

    public function blockDevice(Request $request, SecurityDevice $securityDevice): JsonResponse|RedirectResponse
    {
        return $this->createManualBlock($request, 'device', $securityDevice->id, null);
    }

    public function allowlist(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'scope' => ['required', 'in:ip,device,account'],
            'security_device_id' => ['nullable', 'integer', 'exists:security_devices,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'ip_address' => ['nullable', 'ip'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        abort_if($data['scope'] === 'ip' && empty($data['ip_address']), 422);
        abort_if($data['scope'] === 'device' && empty($data['security_device_id']), 422);
        abort_if($data['scope'] === 'account' && empty($data['user_id']), 422);

        $entry = SecurityAllowlistEntry::create([
            'scope' => $data['scope'],
            'security_device_id' => $data['scope'] === 'device' ? $data['security_device_id'] : null,
            'user_id' => $data['scope'] === 'account' ? $data['user_id'] : null,
            'ip_address' => $data['scope'] === 'ip' ? $data['ip_address'] : null,
            'expires_at' => now()->addMinutes((int) $data['duration_minutes']),
            'created_by' => $request->user()->id,
            'admin_note' => $data['note'],
        ]);
        AuditLogger::record('allowlist_added', 'medium', 'Administrator created a temporary allowlist exception.', [
            'allowlist_entry_id' => $entry->id,
            'scope' => $entry->scope,
            'admin_note' => $data['note'],
        ], $request);
        return $this->adminSaved($request, 'Temporary allowlist entry created. Other scopes remain protected.', [
            'allowlist_id' => $entry->id,
        ]);
    }

    private function createManualBlock(Request $request, string $scope, ?int $deviceId, ?int $userId): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $block = SecurityBlock::create([
            'scope' => $scope,
            'security_device_id' => $deviceId,
            'user_id' => $userId,
            'rule_code' => 'manual',
            'reason' => 'Administrator review decision.',
            'starts_at' => now(),
            'blocked_until' => now()->addMinutes((int) $data['duration_minutes']),
            'created_by' => $request->user()->id,
            'admin_note' => $data['note'],
        ]);
        AuditLogger::record('security_block_added', 'high', 'Administrator blocked a device or account.', [
            'security_block_id' => $block->id,
            'scope' => $scope,
            'admin_note' => $data['note'],
        ], $request);
        return $this->adminSaved($request, 'Block created.', [
            'block_id' => $block->id, 'block_url' => route('admin.blocks.show', $block),
        ]);
    }

    private function note(Request $request): string
    {
        return $request->validate(['note' => ['required', 'string', 'min:8', 'max:500']])['note'];
    }
}
