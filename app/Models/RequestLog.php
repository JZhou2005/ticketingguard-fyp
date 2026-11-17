<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RequestLog extends Model
{
    protected $fillable = [
        'user_id', 'session_id', 'security_device_id', 'ip_address', 'endpoint',
        'method', 'status_code', 'user_agent', 'browser_family', 'os_family',
    ];
}
