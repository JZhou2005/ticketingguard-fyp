<?php

namespace App\Services;

use Illuminate\Http\Request;

class ClientAddress
{
    public static function ip(Request $request): string
    {
        // Railway's public HTTP edge overwrites X-Real-IP. This mode must only
        // be used when the application is reachable through that trusted edge.
        if (config('security.client_ip_source') === 'railway_edge') {
            $edgeIp = $request->header('X-Real-IP');
            if (is_string($edgeIp) && filter_var($edgeIp, FILTER_VALIDATE_IP)) {
                return $edgeIp;
            }
        }

        return $request->server('REMOTE_ADDR') ?: 'unknown';
    }
}
