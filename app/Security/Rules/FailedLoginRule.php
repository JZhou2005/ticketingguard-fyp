<?php

namespace App\Security\Rules;

use App\Models\SecurityEvent;
use App\Models\BlacklistedIp;
use App\Models\SecuritySetting;
use App\Security\Contracts\ThreatSignalRule;
use Illuminate\Http\Request;

class FailedLoginRule implements ThreatSignalRule
{
    public function evaluate(Request $request): ?array
    {
        $window = SecuritySetting::number('login_window_minutes', 5);
        $resetEventId = BlacklistedIp::query()->where('ip_address', $request->ip())
            ->value('login_failure_reset_event_id');
        $failures = SecurityEvent::query()
            ->where('ip_address', $request->ip())
            ->where('event_type', 'login_failure')
            ->where('created_at', '>=', now()->subMinutes($window))
            ->when($resetEventId, fn ($query, $id) => $query->where('id', '>', $id))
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
