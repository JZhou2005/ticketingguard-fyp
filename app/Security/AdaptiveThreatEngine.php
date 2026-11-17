<?php

namespace App\Security;

use App\Models\SecuritySetting;
use App\Models\ThreatAssessment;
use App\Services\ClientAddress;
use App\Security\Contracts\ThreatSignalRule;
use Illuminate\Http\Request;

class AdaptiveThreatEngine
{
    /**
     * @param array<int, ThreatSignalRule> $rules
     */
    public function __construct(private readonly array $rules) {}

    public function assess(Request $request): ThreatAssessmentResult
    {
        $signals = [];

        foreach ($this->rules as $rule) {
            $signal = $rule->evaluate($request);
            if ($signal !== null) {
                $signals[] = $signal;
            }
        }

        $score = min(10, array_sum(array_column($signals, 'score')));
        [$riskLevel, $recommendedAction] = $this->classify($score);

        return new ThreatAssessmentResult($score, $riskLevel, $recommendedAction, $signals);
    }

    public function record(Request $request, ThreatAssessmentResult $result): ThreatAssessment
    {
        return ThreatAssessment::create([
            'user_id' => $request->user()?->id,
            'security_device_id' => $request->attributes->get('security_device_id'),
            'session_hash' => $this->sessionHash($request),
            'ip_address' => ClientAddress::ip($request),
            'endpoint' => $request->path(),
            'method' => $request->method(),
            'score' => $result->score,
            'risk_level' => $result->riskLevel,
            'recommended_action' => $result->recommendedAction,
            'signals' => $result->signals ?: null,
        ]);
    }

    public function sessionHash(Request $request): ?string
    {
        if (! $request->hasSession()) {
            return null;
        }

        return hash_hmac('sha256', $request->session()->getId(), (string) config('app.key'));
    }

    private function classify(int $score): array
    {
        $monitor = SecuritySetting::number('risk_monitor_threshold', 2);
        $throttle = max($monitor, SecuritySetting::number('risk_throttle_threshold', 4));
        $challenge = max($throttle, SecuritySetting::number('risk_challenge_threshold', 6));
        $block = max($challenge, SecuritySetting::number('risk_block_threshold', 9));

        return match (true) {
            $score >= $block => ['critical', 'block'],
            $score >= $challenge => ['high', 'challenge'],
            $score >= $throttle => ['medium', 'throttle'],
            $score >= $monitor => ['medium', 'monitor'],
            default => ['low', 'allow'],
        };
    }
}
