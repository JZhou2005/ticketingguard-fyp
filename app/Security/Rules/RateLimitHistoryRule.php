<?php

namespace App\Security\Rules;

use App\Models\SecurityEvent;
use App\Security\Contracts\ThreatSignalRule;
use Illuminate\Http\Request;

class RateLimitHistoryRule implements ThreatSignalRule
{
    public function evaluate(Request $request): ?array
    {
        $triggers = SecurityEvent::query()
            ->where('ip_address', $request->ip())
            ->where('event_type', 'rate_limit_trigger')
            ->where('created_at', '>=', now()->subMinutes(10))
            ->count();

        if ($triggers === 0) {
            return null;
        }

        return [
            'name' => 'recent_rate_limit_triggers',
            'score' => min(9, $triggers * 3),
            'description' => "{$triggers} rate-limit violation(s) were recorded in the last ten minutes.",
            'evidence' => ['count' => $triggers, 'window_minutes' => 10],
        ];
    }
}
