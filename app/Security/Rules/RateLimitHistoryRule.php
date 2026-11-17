<?php

namespace App\Security\Rules;

use App\Models\SecurityEvent;
use App\Security\Contracts\ThreatSignalRule;
use App\Services\IdentityBlocks;
use Illuminate\Http\Request;

class RateLimitHistoryRule implements ThreatSignalRule
{
    public function __construct(private readonly IdentityBlocks $blocks) {}

    public function evaluate(Request $request): ?array
    {
        $deviceId = $request->attributes->get('security_device_id');
        if (! $deviceId) {
            return null;
        }
        $query = SecurityEvent::query()
            ->where('security_device_id', $deviceId)
            ->where('event_type', 'rate_limit_trigger')
            ->where('created_at', '>=', now()->subMinutes(10))
            ->when($this->blocks->resetEventId($request),
                fn ($query, $id) => $query->where('id', '>', $id));
        $triggers = $query->count();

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
