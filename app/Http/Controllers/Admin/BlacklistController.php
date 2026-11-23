<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Admin\Concerns\RespondsToAdminRequests;
use App\Models\BlacklistedIp;
use App\Models\SecurityBlock;
use App\Services\AuditLogger;
use App\Services\AdminBlockEvidence;
use App\Services\AdminBlockVersion;
use App\Services\IpAccessRestorer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BlacklistController extends Controller
{
    use RespondsToAdminRequests;

    public function index(Request $request): View|JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'sort' => ['nullable', 'in:newest,oldest,expires'],
        ]);
        $search = $filters['search'] ?? null;
        $status = $filters['status'] ?? null;
        $sort = $filters['sort'] ?? 'newest';
        $ipQuery = BlacklistedIp::query()
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->where('ip_address', 'like', '%'.$search.'%')
                ->orWhere('reason', 'like', '%'.$search.'%')))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true)
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now())))
            ->when($status === 'inactive', fn ($query) => $query->where(fn ($query) => $query
                ->where('is_active', false)->orWhere('ends_at', '<=', now())));
        $subjectQuery = SecurityBlock::query()
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->where('scope', 'like', '%'.$search.'%')
                ->orWhere('rule_code', 'like', '%'.$search.'%')
                ->orWhereHas('user', fn ($query) => $query->where('email', 'like', '%'.$search.'%'))))
            ->when($status === 'active', fn ($query) => $query->effective())
            ->when($status === 'inactive', fn ($query) => $query->where(fn ($query) => $query
                ->whereNotNull('released_at')->orWhere('blocked_until', '<=', now())));
        match ($sort) {
            'oldest' => [$ipQuery->oldest(), $subjectQuery->oldest()],
            'expires' => [$ipQuery->orderBy('ends_at'), $subjectQuery->orderBy('blocked_until')],
            default => [$ipQuery->latest(), $subjectQuery
                ->orderByRaw('CASE WHEN released_at IS NULL AND blocked_until > ? THEN 0 ELSE 1 END', [now()])->latest()],
        };
        $entries = $ipQuery->paginate(20, ['*'], 'page')->withQueryString();
        $subjectBlocks = $subjectQuery->paginate(20, ['*'], 'block_page')->withQueryString();
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'Blocks loaded.', 'data' => [
                'ips' => $entries->getCollection()->map(fn (BlacklistedIp $entry): array => [
                    'ip' => $entry->ip_address, 'reason' => $entry->reason,
                    'risk' => $entry->risk_level,
                    'starts_at' => $entry->starts_at?->format('d M H:i'),
                    'ends_at' => $entry->ends_at?->format('d M H:i') ?? 'indefinite',
                    'status' => $entry->is_active && (! $entry->ends_at || $entry->ends_at->isFuture()) ? 'Active' : 'Inactive',
                    'url' => route('admin.blacklist.show', $entry),
                ])->values(),
                'subjects' => $subjectBlocks->getCollection()->map(fn (SecurityBlock $block): array => [
                    'label' => 'Block #'.$block->id,
                    'subject' => ucfirst($block->scope).' #'.($block->security_device_id ?? $block->user_id),
                    'rule' => $block->rule_code,
                    'starts_at' => $block->starts_at->format('d M H:i'),
                    'ends_at' => $block->blocked_until->format('d M H:i'),
                    'status' => ! $block->released_at && $block->blocked_until->isFuture() ? 'Active' : ($block->released_at ? 'Released' : 'Expired'),
                    'url' => route('admin.blocks.show', $block),
                ])->values(),
                'ip_page' => $entries->currentPage(), 'ip_pages' => $entries->lastPage(), 'ip_total' => $entries->total(),
                'block_page' => $subjectBlocks->currentPage(), 'block_pages' => $subjectBlocks->lastPage(),
                'block_total' => $subjectBlocks->total(),
            ]]);
        }
        return view('admin.blacklist', [
            'entries' => $entries,
            'subjectBlocks' => $subjectBlocks,
        ]);
    }

    public function show(BlacklistedIp $blacklistedIp, AdminBlockEvidence $evidence): View
    {
        return view('admin.block-detail', [
            'ipBlock' => $blacklistedIp,
            'subjectBlock' => null,
            'ip' => $blacklistedIp->ip_address,
            'evidence' => $evidence->forIp($blacklistedIp->ip_address),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'ip_address' => ['required', 'ip'],
            'reason' => ['required', 'string', 'max:255'],
            'risk_level' => ['required', 'in:low,medium,high,critical'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:43200'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        BlacklistedIp::updateOrCreate(['ip_address' => $validated['ip_address']], [
            'reason' => $validated['reason'],
            'risk_level' => $validated['risk_level'],
            'starts_at' => now(),
            'ends_at' => now()->addMinutes((int) $validated['duration_minutes']),
            'is_active' => true,
            'created_by' => $request->user()->id,
            'rule_code' => 'manual',
        ]);
        AuditLogger::record('blacklist_added', 'high', 'Administrator manually added an IP address to the blacklist.', [
            'target_ip' => $validated['ip_address'],
            'admin_note' => $validated['note'],
        ], $request);
        return $this->adminSaved($request, 'IP address added to the blacklist.');
    }

    public function destroy(Request $request, BlacklistedIp $blacklistedIp, IpAccessRestorer $restorer): JsonResponse|RedirectResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'min:8', 'max:500']])['note'];
        AdminBlockVersion::requireFresh($request, $blacklistedIp);
        $restorer->restore($blacklistedIp, 'admin', $request, $note);
        return $this->adminSaved($request, 'Access restored for this IP. New failed logins will start a fresh attempt count.', [
            'state' => 'released', 'version' => AdminBlockVersion::of($blacklistedIp->fresh()),
        ]);
    }

    public function extend(Request $request, BlacklistedIp $blacklistedIp): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        AdminBlockVersion::requireFresh($request, $blacklistedIp);
        $base = $blacklistedIp->ends_at?->isFuture() ? $blacklistedIp->ends_at : now();
        $blacklistedIp->update(['ends_at' => $base->copy()->addMinutes((int) $data['duration_minutes']), 'is_active' => true]);
        AuditLogger::record('ip_block_extended', 'high', 'Administrator extended an IP block.', [
            'target_ip' => $blacklistedIp->ip_address,
            'duration_minutes' => $data['duration_minutes'],
            'admin_note' => $data['note'],
        ], $request);
        return $this->adminSaved($request, 'IP block extended.', [
            'state' => 'active', 'ends_at' => $blacklistedIp->ends_at?->format('d M Y H:i:s'),
            'version' => AdminBlockVersion::of($blacklistedIp->fresh()),
        ]);
    }
}
