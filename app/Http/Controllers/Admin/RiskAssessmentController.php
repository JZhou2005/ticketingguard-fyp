<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ThreatAssessment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RiskAssessmentController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'level' => ['nullable', 'in:low,medium,high,critical'],
            'action' => ['nullable', 'in:allow,monitor,throttle,challenge,block'],
            'sort' => ['nullable', 'in:newest,oldest,score'],
        ]);
        $query = ThreatAssessment::query()->with('user')
            ->when($filters['search'] ?? null, function ($query, $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('ip_address', 'like', '%'.$search.'%')
                        ->orWhere('endpoint', 'like', '%'.$search.'%');
                });
            })
            ->when($filters['level'] ?? null, fn ($query, $level) => $query->where('risk_level', $level))
            ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('recommended_action', $action));
        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->oldest(),
            'score' => $query->orderByDesc('score')->latest(),
            default => $query->latest(),
        };
        $assessments = $query->paginate(20)->withQueryString();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'Risk assessments loaded.', 'data' => [
                'rows' => $assessments->getCollection()->map(fn (ThreatAssessment $item): array => [
                    'time' => $item->created_at->format('d M, H:i:s'),
                    'score' => $item->score,
                    'level' => $item->risk_level,
                    'action' => $item->recommended_action,
                    'method' => $item->method,
                    'endpoint' => $item->endpoint,
                    'ip' => $item->ip_address,
                    'actor' => $item->user?->email ?? 'Guest',
                    'signals' => collect($item->signals ?? [])->pluck('description')->join(' ') ?: 'No elevated signals.',
                ])->values(),
                'page' => $assessments->currentPage(), 'pages' => $assessments->lastPage(),
                'total' => $assessments->total(),
            ]]);
        }

        return view('admin.risk-assessments', compact('assessments'));
    }
}
