<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAlert;
use App\Models\AccessRecoveryRequest;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminAlertController extends Controller
{
    public function index(): View
    {
        return view('admin.alerts', [
            'alerts' => AdminAlert::query()->with('blacklistedIp', 'securityBlock.device')
                ->latest()->paginate(20),
            'recoveryRequests' => AccessRecoveryRequest::query()->with('blacklistedIp', 'securityBlock.device')
                ->latest()->paginate(20, ['*'], 'recovery_page'),
        ]);
    }

    public function summary(): JsonResponse
    {
        return response()->json([
            'unreviewed' => AdminAlert::query()->unreviewed()->count()
                + AccessRecoveryRequest::query()->unreviewed()->count(),
        ]);
    }

    public function acknowledge(Request $request, AdminAlert $alert): RedirectResponse
    {
        if (! $alert->acknowledged_at) {
            $alert->update(['acknowledged_at' => now()]);
            AuditLogger::record('admin_alert_reviewed', 'low', 'Administrator reviewed a failed-login block alert.', [
                'alert_id' => $alert->id,
                'target_ip' => $alert->blacklistedIp?->ip_address ?? $alert->securityBlock?->device?->last_ip_address,
                'security_block_id' => $alert->security_block_id,
            ], $request);
        }
        return back()->with('success', 'Alert marked as reviewed. The IP remains blocked until you allow access or its block expires.');
    }

    public function acknowledgeRecovery(Request $request, AccessRecoveryRequest $recovery): RedirectResponse
    {
        if (! $recovery->reviewed_at) {
            $recovery->update(['reviewed_at' => now()]);
            AuditLogger::record('access_recovery_reviewed', 'low', 'Administrator reviewed an access recovery request.', [
                'recovery_request_id' => $recovery->id,
                'target_ip' => $recovery->ip_address,
            ], $request);
        }

        return back()->with('success', 'Request marked reviewed. The IP remains blocked until you allow access or the block expires.');
    }
}
