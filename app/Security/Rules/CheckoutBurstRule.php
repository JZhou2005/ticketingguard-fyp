<?php

namespace App\Security\Rules;

use App\Models\RequestLog;
use App\Security\Contracts\ThreatSignalRule;
use Illuminate\Http\Request;

class CheckoutBurstRule implements ThreatSignalRule
{
    public function evaluate(Request $request): ?array
    {
        if (! $request->routeIs('checkout.process')) {
            return null;
        }

        $attempts = RequestLog::query()
            ->where('ip_address', $request->ip())
            ->where('endpoint', $request->path())
            ->where('created_at', '>=', now()->subMinute())
            ->count();

        if ($attempts < 3) {
            return null;
        }

        return [
            'name' => 'checkout_burst',
            'score' => 2,
            'description' => 'Repeated checkout activity was detected within one minute.',
            'evidence' => ['count' => $attempts, 'window_seconds' => 60],
        ];
    }
}
