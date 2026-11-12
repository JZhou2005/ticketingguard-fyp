<?php

namespace App\Http\Middleware;

use App\Models\BlacklistedIp;
use App\Models\RequestLog;
use App\Models\SecurityEvent;
use App\Models\SecuritySetting;
use App\Security\AdaptiveThreatEngine;
use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ThreatMonitoring
{
    public function __construct(private readonly AdaptiveThreatEngine $threatEngine) {}

    public function handle(Request $request, Closure $next): Response
    {
        $ip = $request->ip() ?? 'unknown';

        $blacklist = BlacklistedIp::query()->effective()->where('ip_address', $ip)->first();
        if ($blacklist) {
            AuditLogger::record('blocked_request', 'high', 'Request blocked because the IP address is blacklisted.', [
                'endpoint' => $request->path(),
                'blacklist_reason' => $blacklist->reason,
            ], $request);
            $this->recordRequest($request, 403);

            return response()->view('errors.blocked', compact('blacklist'), 403);
        }

        $riskResult = $this->threatEngine->assess($request);
        $assessment = $this->threatEngine->record($request, $riskResult);
        $request->attributes->set('threat_assessment_id', $assessment->id);
        $request->attributes->set('threat_score', $riskResult->score);

        if ($riskResult->recommendedAction === 'block') {
            return $this->blockAdaptiveThreat($request, $riskResult->score);
        }

        if ($riskResult->recommendedAction === 'challenge' && $request->hasSession()) {
            $request->session()->put('security_challenge', [
                'assessment_id' => $assessment->id,
                'score' => $riskResult->score,
                'signals' => array_column($riskResult->signals, 'name'),
                'expires_at' => now()->addMinutes(10)->toIso8601String(),
            ]);
        }

        [$limit, $windowSeconds, $endpointOnly] = $this->rateRule($request);
        $query = RequestLog::query()
            ->where('ip_address', $ip)
            ->where('created_at', '>=', now()->subSeconds($windowSeconds));

        if ($endpointOnly) {
            $query->where('endpoint', $request->path());
        }

        if ($query->count() >= $limit) {
            AuditLogger::record('rate_limit_trigger', 'medium', 'Request rejected because the configured request threshold was exceeded.', [
                'endpoint' => $request->path(),
                'limit' => $limit,
                'window_seconds' => $windowSeconds,
            ], $request);
            $this->escalateIfNecessary($request);
            $this->recordRequest($request, 429);

            return response()->view('errors.rate-limited', ['retryAfter' => $windowSeconds], 429, [
                'Retry-After' => (string) $windowSeconds,
            ]);
        }

        $response = $next($request);
        $this->recordRequest($request, $response->getStatusCode());

        return $response;
    }

    private function rateRule(Request $request): array
    {
        if ($request->routeIs('login.attempt')) {
            return [SecuritySetting::number('login_attempt_limit', 10), SecuritySetting::number('login_window_minutes', 5) * 60, true];
        }
        if ($request->routeIs('checkout.process')) {
            return [SecuritySetting::number('checkout_request_limit', 10), 60, true];
        }
        return [SecuritySetting::number('general_request_limit', 100), 60, false];
    }

    private function escalateIfNecessary(Request $request): void
    {
        $triggerCount = SecurityEvent::query()
            ->where('ip_address', $request->ip())
            ->where('event_type', 'rate_limit_trigger')
            ->where('created_at', '>=', now()->subMinutes(10))
            ->count();

        if ($triggerCount < SecuritySetting::number('blacklist_after_rate_limits', 3)) {
            return;
        }

        $duration = SecuritySetting::number('blacklist_duration_minutes', 60);
        BlacklistedIp::updateOrCreate(['ip_address' => $request->ip()], [
            'reason' => 'Automatically blocked after repeated rate-limit violations.',
            'risk_level' => 'high',
            'starts_at' => now(),
            'ends_at' => now()->addMinutes($duration),
            'is_active' => true,
            'created_by' => null,
        ]);
        AuditLogger::record('blacklist_added', 'high', 'IP address dynamically added to the blacklist.', [
            'duration_minutes' => $duration,
            'trigger' => 'repeated_rate_limit',
        ], $request);
    }

    private function recordRequest(Request $request, int $statusCode): void
    {
        RequestLog::create([
            'user_id' => $request->user()?->id,
            'session_id' => $this->threatEngine->sessionHash($request),
            'ip_address' => $request->ip() ?? 'unknown',
            'endpoint' => $request->path(),
            'method' => $request->method(),
            'status_code' => $statusCode,
            'user_agent' => $request->userAgent(),
        ]);
    }

    private function blockAdaptiveThreat(Request $request, int $score): Response
    {
        $duration = SecuritySetting::number('blacklist_duration_minutes', 60);
        $blacklist = BlacklistedIp::updateOrCreate(['ip_address' => $request->ip()], [
            'reason' => "Adaptive threat score {$score} reached the configured blocking threshold.",
            'risk_level' => 'critical',
            'starts_at' => now(),
            'ends_at' => now()->addMinutes($duration),
            'is_active' => true,
            'created_by' => null,
        ]);

        AuditLogger::record('adaptive_block', 'critical', 'Request blocked by the adaptive threat engine.', [
            'score' => $score,
            'duration_minutes' => $duration,
            'assessment_id' => $request->attributes->get('threat_assessment_id'),
        ], $request);
        $this->recordRequest($request, 403);

        return response()->view('errors.blocked', compact('blacklist'), 403);
    }
}
