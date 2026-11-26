<?php

namespace App\Http\Middleware;

use App\Models\BlacklistedIp;
use App\Models\RequestLog;
use App\Models\SecurityEvent;
use App\Models\SecuritySetting;
use App\Models\User;
use App\Security\AdaptiveThreatEngine;
use App\Services\AuditLogger;
use App\Services\ClientAddress;
use App\Services\IdentityBlocks;
use App\Services\UserAgentSummary;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

class ThreatMonitoring
{
    public function __construct(
        private readonly AdaptiveThreatEngine $threatEngine,
        private readonly IdentityBlocks $blocks,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $ip = ClientAddress::ip($request);

        // Only the recovery form is reachable from a blocked IP. It does not
        // authenticate, purchase, or lift the block; the controller caps sends.
        if ($request->is('access-help') && in_array($request->method(), ['GET', 'POST'], true)) {
            $limit = $request->isMethod('POST') ? 10 : 30;
            $key = 'access-help:'.$request->method().':'.($this->blocks->deviceId($request) ?: $ip);
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                $retryAfter = RateLimiter::availableIn($key);
                $this->recordRequest($request, 429);
                return response()->view('errors.rate-limited', [
                    'retryAfter' => $retryAfter,
                    'retryAt' => now()->addSeconds($retryAfter),
                    'retryUrl' => $request->getRequestUri(),
                    'showRecoveryLink' => false,
                ], 429, [
                    'Retry-After' => (string) $retryAfter,
                ]);
            }
            RateLimiter::hit($key, 60);
            $response = $next($request);
            $this->recordRequest($request, $response->getStatusCode());
            return $response;
        }

        // An authenticated administrator can always reach the control plane.
        if ($request->user()?->isAdmin()) {
            $response = $next($request);
            // Frequent admin reads are control-plane traffic, not attack evidence.
            if (! $this->isAdminTelemetryRead($request)) {
                $this->recordRequest($request, $response->getStatusCode());
            }
            return $response;
        }

        $adminLogin = $this->isAdminLoginAttempt($request);
        $subjectBlock = $this->blocks->activeSubjectBlock($request);
        if ($subjectBlock && ! $adminLogin && ! $request->routeIs('login')) {
            AuditLogger::record('blocked_request', 'high', 'Request blocked for this device or account.', [
                'security_block_id' => $subjectBlock->id, 'endpoint' => $request->path(),
            ], $request);
            return $this->blockedResponse($request, $subjectBlock->reason, $subjectBlock->blocked_until, ucfirst($subjectBlock->scope).' block #'.$subjectBlock->id);
        }

        $blacklist = $this->blocks->activeIpBlock($request);
        if ($blacklist && ! $adminLogin && ! $request->routeIs('login')) {
            AuditLogger::record('blocked_request', 'high', 'Request blocked by an IP-level rule.', [
                'endpoint' => $request->path(), 'blacklist_reason' => $blacklist->reason,
            ], $request);
            return $this->blockedResponse($request, $blacklist->reason, $blacklist->ends_at, 'IP block #'.$blacklist->id);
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
        $query = RequestLog::query()->where('created_at', '>=', now()->subSeconds($windowSeconds));
        if ($request->user()) {
            $query->where('user_id', $request->user()->id);
        } elseif ($this->blocks->deviceId($request)) {
            $query->where('security_device_id', $this->blocks->deviceId($request));
        } else {
            $query->where('ip_address', $ip);
        }

        if ($endpointOnly) {
            $query->where('endpoint', $request->path());
        }
        if ($resetId = $this->blocks->resetRequestId($request)) {
            $query->where('id', '>', $resetId);
        }
        if ($query->count() >= $limit) {
            AuditLogger::record('rate_limit_trigger', 'medium', 'Request rejected because the configured request threshold was exceeded.', [
                'endpoint' => $request->path(),
                'limit' => $limit,
                'window_seconds' => $windowSeconds,
            ], $request);
            $this->escalateIfNecessary($request);
            $this->recordRequest($request, 429);
            $retryAfter = $windowSeconds;
            return response()->view('errors.rate-limited', [
                'retryAfter' => $retryAfter,
                'retryAt' => now()->addSeconds($retryAfter),
                'retryUrl' => $request->getRequestUri(),
                'showRecoveryLink' => true,
            ], 429, [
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
        $query = SecurityEvent::query()
            ->where('security_device_id', $this->blocks->deviceId($request))
            ->where('event_type', 'rate_limit_trigger')
            ->where('created_at', '>=', now()->subMinutes(10))
            ->when($this->blocks->resetEventId($request), fn ($query, $id) => $query->where('id', '>', $id));
        $triggerCount = $query->count();

        if ($triggerCount < SecuritySetting::number('blacklist_after_rate_limits', 3)) {
            return;
        }

        if ($this->blocks->deviceId($request)) {
            $this->blocks->blockDevice($request, 'repeated_rate_limit', 'Repeated request-limit violations from this device.');
        }
        if ($request->user()) {
            $this->blocks->blockAccount($request, $request->user()->id, 'repeated_rate_limit', 'Repeated request-limit violations from this account.');
        }
        if ($this->blocks->shouldEscalateIp($request)) {
            $this->blocks->blockIp($request, 'multi_identity_abuse', 'Several devices on this network showed abusive activity.');
        }
    }

    private function recordRequest(Request $request, int $statusCode): void
    {
        [$browser, $os] = UserAgentSummary::from($request->userAgent());
        RequestLog::create([
            'user_id' => $request->user()?->id,
            'security_device_id' => $this->blocks->deviceId($request),
            'session_id' => $this->threatEngine->sessionHash($request),
            'ip_address' => ClientAddress::ip($request),
            'endpoint' => $request->path(),
            'method' => $request->method(),
            'status_code' => $statusCode,
            'browser_family' => $browser,
            'os_family' => $os,
        ]);
    }

    private function blockAdaptiveThreat(Request $request, int $score): Response
    {
        $reason = "Adaptive threat score {$score} reached the configured blocking threshold.";
        $block = $this->blocks->blockDevice($request, 'adaptive_score', $reason);
        if ($request->user()) {
            $this->blocks->blockAccount($request, $request->user()->id, 'adaptive_score', $reason);
        }
        if ($this->blocks->shouldEscalateIp($request)) {
            $this->blocks->blockIp($request, 'multi_identity_abuse', 'Several devices on this network showed abusive activity.');
        }
        return $this->blockedResponse($request, $reason, $block->blocked_until, 'Device block #'.$block->id);
    }

    private function blockedResponse(Request $request, string $reason, ?Carbon $until, ?string $reference = null): Response
    {
        $retryAfter = $until ? max(1, $until->getTimestamp() - now()->getTimestamp()) : null;
        $this->recordRequest($request, 429);
        $headers = $retryAfter === null ? [] : ['Retry-After' => (string) $retryAfter];

        return response()->view('errors.identity-blocked', [
            'reason' => $reason,
            'until' => $until,
            'retryAfter' => $retryAfter,
            'retryAt' => $until,
            'reference' => $reference,
            'retryUrl' => $request->getRequestUri(),
        ], 429, $headers);
    }

    private function isAdminLoginAttempt(Request $request): bool
    {
        return $request->routeIs('login.attempt')
            && is_string($request->input('email'))
            && User::query()->where('email', $request->input('email'))
                ->where('role', 'admin')->where('is_active', true)->exists();
    }

    private function isAdminTelemetryRead(Request $request): bool
    {
        return $request->routeIs('admin.dashboard.data', 'admin.alerts.summary')
            || ($request->isMethod('GET') && $request->expectsJson()
                && $request->routeIs('admin.audit-logs', 'admin.blacklist', 'admin.risk-assessments'));
    }
}
