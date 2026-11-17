<?php

namespace App\Http\Middleware;

use App\Models\SecurityDevice;
use App\Services\ClientAddress;
use App\Services\UserAgentSummary;
use App\Services\PruneSecurityData;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class IdentifySecurityDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $name = config('security.device_cookie_name', 'tg_device');
        $token = $request->cookie($name);
        $newToken = ! is_string($token) || ! preg_match('/\A[a-f0-9]{64}\z/D', $token);
        if ($newToken) {
            $token = bin2hex(random_bytes(32));
        }

        $ip = ClientAddress::ip($request);
        [$browser, $os] = UserAgentSummary::from($request->userAgent());
        $device = SecurityDevice::firstOrCreate(
            ['token_hash' => hash_hmac('sha256', $token, (string) config('app.key'))],
            [
                'first_ip_address' => $ip,
                'last_ip_address' => $ip,
                'browser_family' => $browser,
                'os_family' => $os,
                'first_seen_at' => now(),
                'last_seen_at' => now(),
            ],
        );

        if ($device->last_ip_address !== $ip || $device->last_seen_at->lt(now()->subMinutes(5))) {
            $device->update(['last_ip_address' => $ip, 'last_seen_at' => now(), 'browser_family' => $browser, 'os_family' => $os]);
        }

        $request->attributes->set('security_device_id', $device->id);
        $response = $next($request);
        if ($newToken) {
            $response->headers->setCookie(cookie(
                $name, $token, 60 * 24 * 180, '/', null,
                (bool) config('session.secure'), true, false, 'lax',
            ));
        }

        // No scheduler is required for block expiry. Privacy pruning runs at
        // most once per day on the next request after the date changes.
        if (Cache::add('security-prune:'.now()->toDateString(), true, now()->addDay())) {
            app(PruneSecurityData::class)->run();
        }

        return $response;
    }
}
