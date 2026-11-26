<?php

namespace App\Services;

use App\Models\BlacklistedIp;
use App\Models\AdminAlert;
use App\Models\DeviceUserLogin;
use App\Models\SecurityAllowlistEntry;
use App\Models\SecurityBlock;
use App\Models\SecurityDevice;
use App\Models\SecurityEvent;
use Illuminate\Http\Request;

class IdentityBlocks
{
    public function deviceId(Request $request): ?int
    {
        $id = $request->attributes->get('security_device_id');
        return is_numeric($id) ? (int) $id : null;
    }

    public function resetEventId(Request $request): ?int
    {
        return $this->resetMarker($request, 'event_reset_id');
    }

    public function resetRequestId(Request $request): ?int
    {
        return $this->resetMarker($request, 'request_reset_id');
    }

    private function resetMarker(Request $request, string $column): ?int
    {
        $deviceId = $this->deviceId($request);
        $userId = $request->user()?->id;
        if (! $deviceId && ! $userId) return null;
        return SecurityBlock::query()->whereNotNull('released_at')
            ->where(function ($query) use ($deviceId, $userId): void {
                if ($deviceId) $query->where('security_device_id', $deviceId);
                if ($userId) {
                    $deviceId ? $query->orWhere('user_id', $userId) : $query->where('user_id', $userId);
                }
            })->max($column);
    }

    public function activeSubjectBlock(Request $request): ?SecurityBlock
    {
        if ($request->user()?->isAdmin()) {
            return null;
        }

        $deviceId = $this->deviceId($request);
        $userId = $request->user()?->id;
        if (! $deviceId && ! $userId) {
            return null;
        }

        $blocks = SecurityBlock::query()->effective()
            ->where(function ($query) use ($deviceId, $userId): void {
                if ($deviceId) {
                    $query->where('security_device_id', $deviceId);
                }
                if ($userId) {
                    $deviceId ? $query->orWhere('user_id', $userId) : $query->where('user_id', $userId);
                }
            })
            // When more than one device/account block applies, access is not
            // safe to restore until the longest active block has expired.
            ->orderByDesc('blocked_until')->orderByDesc('starts_at')->get();

        foreach ($blocks as $block) {
            if (! $this->isAllowlisted($block->scope, $deviceId, $userId, null)) {
                return $block;
            }
        }
        return null;
    }

    public function activeIpBlock(Request $request): ?BlacklistedIp
    {
        $ip = ClientAddress::ip($request);
        $block = BlacklistedIp::query()->effective()->where('ip_address', $ip)->first();
        if (! $block) {
            return null;
        }

        if ($request->user()?->isAdmin()) {
            return null;
        }

        if ($this->isAllowlisted('ip', null, null, $ip)) {
            return null;
        }

        $deviceId = $this->deviceId($request);
        $automatic = $block->rule_code && $block->rule_code !== 'manual' && ! $block->created_by;
        if ($automatic && $deviceId && $this->trustedBeforeBlock($deviceId, $block)) {
            return null;
        }

        return $block;
    }

    public function blockDevice(Request $request, string $rule, string $reason): SecurityBlock
    {
        $deviceId = $this->deviceId($request);
        if (! $deviceId) {
            throw new \LogicException('A device identity is required before blocking a device.');
        }

        $existing = SecurityBlock::query()->effective()->where('security_device_id', $deviceId)->first();
        if ($existing) {
            return $existing;
        }

        $previous = SecurityBlock::query()->where('security_device_id', $deviceId)
            ->where('starts_at', '>=', now()->subDay())->count();
        $minutes = $previous > 0 ? 1440 : 60;
        $block = SecurityBlock::create([
            'scope' => 'device', 'security_device_id' => $deviceId,
            'rule_code' => $rule, 'reason' => $reason,
            'starts_at' => now(), 'blocked_until' => now()->addMinutes($minutes),
            'escalation_level' => $previous,
        ]);
        AuditLogger::record('device_block_added', 'high', $reason, [
            'security_block_id' => $block->id, 'duration_minutes' => $minutes,
            'rule_code' => $rule,
        ], $request);

        return $block;
    }

    public function blockAccount(Request $request, int $userId, string $rule, string $reason): SecurityBlock
    {
        $existing = SecurityBlock::query()->effective()->where('user_id', $userId)->first();
        if ($existing) {
            return $existing;
        }

        $previous = SecurityBlock::query()->where('user_id', $userId)
            ->where('starts_at', '>=', now()->subDay())->count();
        $minutes = $previous > 0 ? 1440 : 60;
        $block = SecurityBlock::create([
            'scope' => 'account', 'user_id' => $userId,
            'rule_code' => $rule, 'reason' => $reason,
            'starts_at' => now(), 'blocked_until' => now()->addMinutes($minutes),
            'escalation_level' => $previous,
        ]);
        AuditLogger::record('account_block_added', 'high', $reason, [
            'security_block_id' => $block->id, 'duration_minutes' => $minutes,
            'rule_code' => $rule,
        ], $request);

        return $block;
    }

    public function blockIp(Request $request, string $rule, string $reason): BlacklistedIp
    {
        $ip = ClientAddress::ip($request);
        $previous = BlacklistedIp::query()->where('ip_address', $ip)->first();
        if ($previous && $previous->is_active && (! $previous->ends_at || $previous->ends_at->isFuture())) {
            return $previous;
        }

        $level = $previous ? min(2, $previous->escalation_level + 1) : 0;
        $minutes = [15, 60, 1440][$level];
        $block = BlacklistedIp::updateOrCreate(['ip_address' => $ip], [
            'rule_code' => $rule, 'reason' => $reason, 'risk_level' => 'high',
            'starts_at' => now(), 'ends_at' => now()->addMinutes($minutes),
            'is_active' => true, 'created_by' => null, 'escalation_level' => $level,
        ]);
        AuditLogger::record('blacklist_added', 'high', $reason, [
            'target_ip' => $ip, 'duration_minutes' => $minutes, 'rule_code' => $rule,
        ], $request);
        AdminAlert::create([
            'blacklisted_ip_id' => $block->id,
            'type' => 'multi_identity_block',
            'failed_attempts' => SecurityEvent::query()->where('ip_address', $ip)
                ->where('event_type', 'login_failure')->where('created_at', '>=', now()->subMinutes(10))->count(),
        ]);

        return $block;
    }

    public function shouldEscalateIp(Request $request): bool
    {
        $ip = ClientAddress::ip($request);
        $recentFailures = SecurityEvent::query()
            ->where('ip_address', $ip)
            ->whereIn('event_type', ['login_failure', 'rate_limit_trigger'])
            ->where('created_at', '>=', now()->subMinutes(10))
            ->whereNotNull('security_device_id')
            ->selectRaw('security_device_id, count(*) as failures')
            ->groupBy('security_device_id')->get();
        $abusiveDevices = $recentFailures->where('failures', '>=', 3)->count();
        $totalFailures = (int) $recentFailures->sum('failures');
        $newDevices = SecurityDevice::query()->recentlyCreated()
            ->where('first_ip_address', $ip)->count();

        $abusiveAccounts = SecurityEvent::query()->where('ip_address', $ip)
            ->where('event_type', 'rate_limit_trigger')
            ->where('created_at', '>=', now()->subMinutes(10))
            ->whereNotNull('user_id')
            ->selectRaw('user_id, count(*) as violations')
            ->groupBy('user_id')->get()->where('violations', '>=', 3)->count();

        return $abusiveDevices >= 3 || $abusiveAccounts >= 3
            || ($newDevices >= 5 && $totalFailures >= 10);
    }

    public function isAllowlisted(string $scope, ?int $deviceId, ?int $userId, ?string $ip): bool
    {
        return SecurityAllowlistEntry::query()->effective()->where('scope', $scope)
            ->when($scope === 'device', fn ($query) => $query->where('security_device_id', $deviceId))
            ->when($scope === 'account', fn ($query) => $query->where('user_id', $userId))
            ->when($scope === 'ip', fn ($query) => $query->where('ip_address', $ip))
            ->exists();
    }

    private function trustedBeforeBlock(int $deviceId, BlacklistedIp $block): bool
    {
        return DeviceUserLogin::query()->where('security_device_id', $deviceId)
            ->whereNotNull('trusted_at')
            ->where('trusted_at', '<', $block->starts_at)
            ->exists()
            && ! SecurityEvent::query()->where('security_device_id', $deviceId)
                ->whereIn('event_type', ['login_failure', 'rate_limit_trigger'])
                ->where('created_at', '>=', now()->subMinutes(10))->exists()
            && ! SecurityBlock::query()->effective()->where('security_device_id', $deviceId)->exists();
    }
}
