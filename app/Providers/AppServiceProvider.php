<?php

namespace App\Providers;

use App\Security\AdaptiveThreatEngine;
use App\Security\Rules\CheckoutBurstRule;
use App\Security\Rules\BehavioralTelemetryRule;
use App\Security\Rules\FailedLoginRule;
use App\Security\Rules\RateLimitHistoryRule;
use App\Security\Rules\RequestVelocityRule;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;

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
        ]));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('security.client_ip_source') === 'railway_edge') {
            URL::forceScheme('https');
        }
    }
}
