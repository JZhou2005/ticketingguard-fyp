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
            'security_device_id' => $request?->attributes->get('security_device_id'),
            'ip_address' => $request ? ClientAddress::ip($request) : null,
            'event_type' => $eventType,
            'severity' => $severity,
            'description' => $description,
            'metadata' => $metadata ?: null,
        ]);
    }
}
