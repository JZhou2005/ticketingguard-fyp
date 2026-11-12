<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isAdmin()) {
            AuditLogger::record(
                'unauthorized_admin_access',
                'high',
                'A non-administrator attempted to access an administrator route.',
                ['endpoint' => $request->path()],
                $request,
            );
            abort(403, 'Administrator access is required.');
        }

        return $next($request);
    }
}
