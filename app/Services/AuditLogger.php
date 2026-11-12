<?php

namespace App\Services;

use App\Models\SecurityEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    public static function record(
        string $eventType,
        string $severity,
        string $description,
        array $metadata = [],
        ?Request $request = null,
        ?int $userId = null,
    ): SecurityEvent {
        $request ??= request();

        return SecurityEvent::create([
            'user_id' => $userId ?? Auth::id(),
            'ip_address' => $request?->ip(),
            'event_type' => $eventType,
            'severity' => $severity,
            'description' => $description,
            'metadata' => $metadata ?: null,
        ]);
    }
}
