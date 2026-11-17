<?php

namespace App\Security\Rules;

use App\Models\RequestLog;
use App\Models\SecuritySetting;
use App\Security\Contracts\ThreatSignalRule;
use App\Services\IdentityBlocks;
use Illuminate\Http\Request;

class RequestVelocityRule implements ThreatSignalRule
{
    public function __construct(private readonly IdentityBlocks $blocks) {}

    public function evaluate(Request $request): ?array
    {
        [$limit, $windowSeconds, $endpointOnly] = $this->ruleFor($request);

        $query = RequestLog::query()->where('created_at', '>=', now()->subSeconds($windowSeconds));
        if ($request->user()) {
            $query->where('user_id', $request->user()->id);
        } elseif ($request->attributes->get('security_device_id')) {
            $query->where('security_device_id', $request->attributes->get('security_device_id'));
        } else {
            return null;
        }

        if ($endpointOnly) {
            $query->where('endpoint', $request->path());
        }
        if ($reset = $this->blocks->resetRequestId($request)) {
            $query->where('id', '>', $reset);
        }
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
