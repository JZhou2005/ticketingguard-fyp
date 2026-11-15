<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(fn () => app(\App\Services\CheckoutHoldService::class)->releaseExpired())->everyMinute();

Artisan::command('security:unblock-ip {ip}', function (\App\Services\IpAccessRestorer $restorer): void {
    if (! app()->environment('local')) {
        $this->error('This recovery command is restricted to the local environment.');
        return;
    }

    $ip = $this->argument('ip');
    if (! filter_var($ip, FILTER_VALIDATE_IP)) {
        $this->error('Enter one valid IP address.');
        return;
    }

    $block = \App\Models\BlacklistedIp::query()->where('ip_address', $ip)->first();
    if (! $block || ! $block->is_active) {
        $this->info('No active block record exists for this IP.');
        return;
    }

    $restorer->restore($block, 'local_console');
    $this->info("Restored access for {$ip}. The audit trail was retained.");
})->purpose('Restore one locally blocked IP without deleting its audit history');
