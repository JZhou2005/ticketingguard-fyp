<?php

return [
    'client_ip_source' => env('SECURITY_CLIENT_IP_SOURCE', env('RAILWAY_ENVIRONMENT_ID') ? 'railway_edge' : 'request'),
    'device_cookie_name' => 'tg_device',
    'request_log_retention_days' => 30,
    'assessment_retention_days' => 30,
    'device_retention_days' => 90,
];
