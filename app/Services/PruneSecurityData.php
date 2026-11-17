<?php

namespace App\Services;

use App\Models\DeviceUserLogin;
use App\Models\RequestLog;
use App\Models\SecurityDevice;
use App\Models\ThreatAssessment;

class PruneSecurityData
{
    public function run(): void
    {
        $requestCutoff = now()->subDays((int) config('security.request_log_retention_days', 30));
        RequestLog::query()->where('created_at', '<', $requestCutoff)->delete();
        ThreatAssessment::query()->where('created_at', '<', now()->subDays((int) config('security.assessment_retention_days', 30)))->delete();

        $deviceCutoff = now()->subDays((int) config('security.device_retention_days', 90));
        DeviceUserLogin::query()->where('last_success_at', '<', $deviceCutoff)->delete();
        SecurityDevice::query()->where('last_seen_at', '<', $deviceCutoff)->delete();
    }
}
