<?php

namespace App\Providers;

use App\Security\AdaptiveThreatEngine;
use App\Security\Rules\CheckoutBurstRule;
use App\Security\Rules\BehavioralTelemetryRule;
use App\Security\Rules\DeviceFingerprintRule;
use App\Security\Rules\FailedLoginRule;
use App\Security\Rules\RateLimitHistoryRule;
use App\Security\Rules\RequestVelocityRule;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AdaptiveThreatEngine::class, fn ($app) => new AdaptiveThreatEngine([
            $app->make(FailedLoginRule::class),
            $app->make(RateLimitHistoryRule::class),
            $app->make(RequestVelocityRule::class),
            $app->make(CheckoutBurstRule::class),
            $app->make(BehavioralTelemetryRule::class),
            $app->make(DeviceFingerprintRule::class),
        ]));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('admin-read', fn (Request $request) => Limit::perMinute(60)
            ->by('admin-read:'.($request->user()?->id ?? $request->ip())));
        if (config('security.client_ip_source') === 'railway_edge') {
            URL::forceScheme('https');
        }
    }
}
