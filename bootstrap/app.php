<?php

use App\Http\Middleware\AdminOnly;
use App\Http\Middleware\IdentifySecurityDevice;
use App\Http\Middleware\ThreatMonitoring;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Railway client identity is resolved from its public edge header by
        // ClientAddress; arbitrary forwarded-for chains are not trusted.
        $middleware->web(append: [IdentifySecurityDevice::class, ThreatMonitoring::class]);
        $middleware->alias(['admin' => AdminOnly::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('admin', 'admin/*') || ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'ok' => false,
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
            ], 422);
        });
    })->create();
