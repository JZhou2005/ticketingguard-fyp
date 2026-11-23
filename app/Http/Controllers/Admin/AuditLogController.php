<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecurityEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date'],
            'event_type' => ['nullable', 'string', 'max:100'],
            'severity' => ['nullable', 'in:low,medium,high,critical'],
            'ip_address' => ['nullable', 'ip'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:newest,oldest,severity'],
        ]);
        $events = SecurityEvent::query()->with('user')
            ->when($validated['date'] ?? null, fn ($query, $date) => $query->whereDate('created_at', $date))
            ->when($validated['event_type'] ?? null, fn ($query, $type) => $query->where('event_type', $type))
            ->when($validated['severity'] ?? null, fn ($query, $severity) => $query->where('severity', $severity))
            ->when($validated['ip_address'] ?? null, fn ($query, $ip) => $query->where('ip_address', $ip))
            ->when($validated['search'] ?? null, function ($query, $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('event_type', 'like', '%'.$search.'%')
                        ->orWhere('description', 'like', '%'.$search.'%')
                        ->orWhere('ip_address', 'like', '%'.$search.'%');
                });
            });
        match ($validated['sort'] ?? 'newest') {
            'oldest' => $events->oldest(),
            'severity' => $events->orderByRaw("CASE severity WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
                ->latest(),
            default => $events->latest(),
        };
        $events = $events->paginate(20)->withQueryString();
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'Audit events loaded.', 'data' => [
                'rows' => $events->getCollection()->map(fn (SecurityEvent $event): array => [
                    'date' => $event->created_at->format('d M Y'),
                    'time' => $event->created_at->format('H:i:s'),
                    'actor' => $event->user?->email ?? 'Guest/system',
                    'ip' => $event->ip_address ?? '—',
                    'event' => $event->event_type,
                    'severity' => $event->severity,
                    'description' => $event->description,
                ])->values(),
                'page' => $events->currentPage(), 'pages' => $events->lastPage(),
                'total' => $events->total(),
            ]]);
        }
        return view('admin.audit-logs', [
            'events' => $events,
            'eventTypes' => SecurityEvent::query()->distinct()->orderBy('event_type')->pluck('event_type'),
        ]);
    }
}
