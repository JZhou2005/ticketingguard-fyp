<?php

namespace App\Security\Rules;

use App\Models\DeviceUserLogin;
use App\Security\Contracts\ThreatSignalRule;
use Illuminate\Http\Request;

class DeviceFingerprintRule implements ThreatSignalRule
{
    public function evaluate(Request $request): ?array
    {
        if (! $request->routeIs('checkout.process')) {
            return null;
        }

        $fingerprint = $request->cookie('tg_fp');
        if (! is_string($fingerprint) || $fingerprint === '') {
            return null;
        }

        $score = 0;
        $reasons = [];
        if (preg_match('/\A[a-f0-9]{64}\z/D', $fingerprint) !== 1) {
            $score += 3;
            $reasons[] = 'invalid fingerprint format';
        }
        if ($request->attributes->get('fingerprint_mismatch')) {
            $score += 4;
            $reasons[] = 'fingerprint changed for the known security device';
        }

        $deviceId = $request->attributes->get('security_device_id');
        if ($deviceId && $request->user()) {
            $accountCount = DeviceUserLogin::query()->where('security_device_id', $deviceId)
                ->distinct('user_id')->count('user_id');
            if ($accountCount >= 3) {
                $score += 2;
                $reasons[] = 'device has been associated with multiple accounts';
            }
        }

        if ($score === 0) {
            return null;
        }

        return [
            'name' => 'device_fingerprint',
            'score' => min(4, $score),
            'description' => 'Device identity signals require additional scrutiny: '.implode(', ', $reasons).'.',
            'evidence' => [
                'fingerprint_present' => true,
                'fingerprint_mismatch' => (bool) $request->attributes->get('fingerprint_mismatch'),
                'security_device_id' => $deviceId,
            ],
        ];
    }
}
