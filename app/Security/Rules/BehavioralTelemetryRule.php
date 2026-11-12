<?php

namespace App\Security\Rules;

use App\Security\Contracts\ThreatSignalRule;
use Illuminate\Http\Request;

class BehavioralTelemetryRule implements ThreatSignalRule
{
    public function evaluate(Request $request): ?array
    {
        if (! $request->routeIs('checkout.process')) {
            return null;
        }

        $passedAt = $request->session()->get('security_challenge_passed_at');
        if ($passedAt && now()->diffInMinutes($passedAt) <= 10) {
            return null;
        }

        $payload = $request->input('telemetry_payload');
        if (! is_string($payload) || $payload === '') {
            return null;
        }

        $data = json_decode($payload, true);
        if (! is_array($data)) {
            return null;
        }

        $points = array_slice(is_array($data['points'] ?? null) ? $data['points'] : [], 0, 60);
        $dwell = max(0, (int) ($data['dwellTimeMs'] ?? 0));
        $score = 0;
        $reasons = [];

        if (! empty($data['isHeadless'])) {
            $score += 3;
            $reasons[] = 'browser automation indicator';
        }

        if ($dwell > 0 && $dwell < 1200) {
            $score += 3;
            $reasons[] = 'checkout reached unusually quickly';
        }

        if (count($points) > 0 && count($points) < 3) {
            $score += 2;
            $reasons[] = 'very limited pointer movement';
        }

        $linearity = $this->linearity($points);
        if (count($points) >= 5 && $linearity >= 0.85) {
            $score += 2;
            $reasons[] = 'highly linear pointer movement';
        }

        if ($score === 0) {
            return null;
        }

        return [
            'name' => 'behavioral_telemetry',
            // Browser telemetry is only a challenge signal; it cannot cause a block by itself.
            'score' => min(6, $score),
            'description' => 'Browser interaction signals require additional scrutiny: '.implode(', ', $reasons).'.',
            'evidence' => [
                'points_count' => count($points),
                'dwell_time_ms' => $dwell,
                'linearity_ratio' => round($linearity, 3),
                'headless_indicator' => ! empty($data['isHeadless']),
                'click_count' => max(0, (int) ($data['clickCount'] ?? 0)),
            ],
        ];
    }

    private function linearity(array $points): float
    {
        if (count($points) < 5) {
            return 0;
        }

        $linearSegments = 0;
        $segmentCount = 0;
        for ($i = 2; $i < count($points); $i++) {
            if (! isset($points[$i - 2]['x'], $points[$i - 2]['y'], $points[$i - 1]['x'], $points[$i - 1]['y'], $points[$i]['x'], $points[$i]['y'])) {
                continue;
            }
            $first = atan2($points[$i - 1]['y'] - $points[$i - 2]['y'], $points[$i - 1]['x'] - $points[$i - 2]['x']);
            $second = atan2($points[$i]['y'] - $points[$i - 1]['y'], $points[$i]['x'] - $points[$i - 1]['x']);
            if (abs($second - $first) < 0.01) {
                $linearSegments++;
            }
            $segmentCount++;
        }

        return $segmentCount > 0 ? $linearSegments / $segmentCount : 0;
    }
}
