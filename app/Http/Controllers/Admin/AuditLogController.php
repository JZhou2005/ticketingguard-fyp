<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecurityEvent;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date'],
            'event_type' => ['nullable', 'string', 'max:100'],
            'severity' => ['nullable', 'in:low,medium,high,critical'],
            'ip_address' => ['nullable', 'ip'],
        ]);
        $events = SecurityEvent::query()->with('user')
            ->when($validated['date'] ?? null, fn ($query, $date) => $query->whereDate('created_at', $date))
            ->when($validated['event_type'] ?? null, fn ($query, $type) => $query->where('event_type', $type))
            ->when($validated['severity'] ?? null, fn ($query, $severity) => $query->where('severity', $severity))
            ->when($validated['ip_address'] ?? null, fn ($query, $ip) => $query->where('ip_address', $ip))
            ->latest()->paginate(20)->withQueryString();
        return view('admin.audit-logs', [
            'events' => $events,
            'eventTypes' => SecurityEvent::query()->distinct()->orderBy('event_type')->pluck('event_type'),
        ]);
    }
}
