<?php

namespace App\Security\Rules;

use App\Models\RequestLog;
use App\Security\Contracts\ThreatSignalRule;
use App\Services\IdentityBlocks;
use Illuminate\Http\Request;

class CheckoutBurstRule implements ThreatSignalRule
{
    public function __construct(private readonly IdentityBlocks $blocks) {}

    public function evaluate(Request $request): ?array
    {
        if (! $request->routeIs('checkout.process')) {
            return null;
        }

        $query = RequestLog::query()
            ->where('user_id', $request->user()?->id)
            ->where('endpoint', $request->path())
            ->where('created_at', '>=', now()->subMinute());
        if ($reset = $this->blocks->resetRequestId($request)) {
            $query->where('id', '>', $reset);
        }
        $attempts = $query->count();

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
