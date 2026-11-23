<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlacklistedIp;
use App\Models\AdminAlert;
use App\Models\AccessRecoveryRequest;
use App\Models\User;
use App\Models\Order;
use App\Models\RequestLog;
use App\Models\SecurityEvent;
use App\Models\SecurityBlock;
use App\Models\SecuritySetting;
use App\Models\ThreatAssessment;
use App\Models\SecurityChallenge;
use App\Models\Ticket;
use App\Services\AdminDashboardSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function data(Request $request, AdminDashboardSnapshot $snapshot): JsonResponse
    {
        $validated = $request->validate(['range' => ['sometimes', 'in:today,24h,7d']]);
        return response()->json([
            'ok' => true,
            'message' => 'Dashboard updated.',
            'data' => $snapshot->build($validated['range'] ?? '24h'),
        ]);
    }

    public function index(): View
    {
        return view('admin.dashboard', [
            'metrics' => [
                'Failed logins today' => SecurityEvent::where('event_type', 'login_failure')->whereDate('created_at', today())->count(),
                'Active blocked IPs' => BlacklistedIp::effective()->count(),
                'Active device/account blocks' => SecurityBlock::effective()->count(),
                'Rate-limit triggers today' => SecurityEvent::where('event_type', 'rate_limit_trigger')->whereDate('created_at', today())->count(),
                'Suspicious requests today' => SecurityEvent::whereIn('severity', ['high', 'critical'])->whereDate('created_at', today())->count(),
                'Transaction rollbacks' => Order::where('status', 'rolled_back')->count(),
                'Requests in last hour' => RequestLog::where('created_at', '>=', now()->subHour())->count(),
                'High-risk assessments today' => ThreatAssessment::where('score', '>=', SecuritySetting::number('risk_challenge_threshold', 6))->whereDate('created_at', today())->count(),
                'Completed challenges' => SecurityChallenge::whereNotNull('completed_at')->count(),
                'Valid e-tickets' => Ticket::where('status', 'valid')->count(),
                'Registered users' => User::where('role', 'user')->count(),
            ],
            'recentEvents' => SecurityEvent::with('user')->latest()->limit(10)->get(),
            'recentOrders' => Order::with('user')->latest()->limit(8)->get(),
            'recentAssessments' => ThreatAssessment::with('user')->latest()->limit(10)->get(),
            'activeAlerts' => AdminAlert::query()->actionable()->with('blacklistedIp', 'securityBlock')
                ->latest()->limit(6)->get(),
            'unreviewedAlertCount' => AdminAlert::query()->unreviewed()->count(),
            'unreviewedRecoveryCount' => AccessRecoveryRequest::query()->unreviewed()->count(),
        ]);
    }
}
