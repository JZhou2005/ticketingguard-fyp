<?php

namespace App\Security\Rules;

use App\Models\RequestLog;
use App\Models\BlacklistedIp;
use App\Models\SecuritySetting;
use App\Security\Contracts\ThreatSignalRule;
use Illuminate\Http\Request;

class RequestVelocityRule implements ThreatSignalRule
{
    public function evaluate(Request $request): ?array
    {
        [$limit, $windowSeconds, $endpointOnly] = $this->ruleFor($request);

        $query = RequestLog::query()
            ->where('ip_address', $request->ip())
            ->where('created_at', '>=', now()->subSeconds($windowSeconds));

        if ($endpointOnly) {
            $query->where('endpoint', $request->path());
        }
        $resetId = BlacklistedIp::query()->where('ip_address', $request->ip())->value('login_request_reset_id');
        if ($resetId) $query->where('id', '>', $resetId);

        $count = $query->count();
        $ratio = $limit > 0 ? $count / $limit : 0;

        if ($ratio < 0.5) {
            return null;
        }

        $score = $ratio >= 0.8 ? 4 : 2;

        return [
            'name' => 'elevated_request_velocity',
            'score' => $score,
            'description' => "Request activity has reached ".round($ratio * 100).'% of the configured limit.',
            'evidence' => [
                'count' => $count,
                'limit' => $limit,
                'window_seconds' => $windowSeconds,
                'endpoint_only' => $endpointOnly,
            ],
        ];
    }

    private function ruleFor(Request $request): array
    {
        if ($request->routeIs('login.attempt')) {
            return [
                SecuritySetting::number('login_attempt_limit', 10),
                SecuritySetting::number('login_window_minutes', 5) * 60,
                true,
            ];
        }

        if ($request->routeIs('checkout.process')) {
            return [SecuritySetting::number('checkout_request_limit', 10), 60, true];
        }

        return [SecuritySetting::number('general_request_limit', 100), 60, false];
    }
}
