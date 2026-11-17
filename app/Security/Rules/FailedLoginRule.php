<?php

namespace App\Security\Rules;

use App\Models\SecurityEvent;
use App\Models\SecuritySetting;
use App\Security\Contracts\ThreatSignalRule;
use App\Services\IdentityBlocks;
use Illuminate\Http\Request;

class FailedLoginRule implements ThreatSignalRule
{
    public function __construct(private readonly IdentityBlocks $blocks) {}

    public function evaluate(Request $request): ?array
    {
        $window = SecuritySetting::number('login_window_minutes', 5);
        $deviceId = $request->attributes->get('security_device_id');
        if (! $deviceId) {
            return null;
        }
        $failures = SecurityEvent::query()
            ->where('security_device_id', $deviceId)
            ->where('event_type', 'login_failure')
            ->where('created_at', '>=', now()->subMinutes($window))
            ->when($this->blocks->resetEventId($request),
                fn ($query, $id) => $query->where('id', '>', $id))
            ->count();

        if ($failures === 0) {
            return null;
        }

        return [
            'name' => 'recent_failed_logins',
            'score' => min(6, $failures * 2),
            'description' => "{$failures} failed login attempt(s) were recorded during the monitoring window.",
            'evidence' => ['count' => $failures, 'window_minutes' => $window],
        ];
    }
}
