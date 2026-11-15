<?php

namespace App\Http\Controllers;

use App\Models\AccessRecoveryRequest;
use App\Models\BlacklistedIp;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccessRecoveryController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        $block = $this->activeBlock($request);
        if (! $block) {
            return redirect()->route('login')->with('success', 'Your IP is not currently blocked. You can try signing in.');
        }

        return view('auth.access-recovery', compact('block'));
    }

    public function store(Request $request): RedirectResponse
    {
        $block = $this->activeBlock($request);
        if (! $block) {
            return redirect()->route('login')->with('success', 'Your IP is not currently blocked. You can try signing in.');
        }

        $validated = $request->validate([
            'contact_email' => ['required', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:500'],
            'website' => ['nullable', 'size:0'],
        ]);

        if (AccessRecoveryRequest::query()->where('ip_address', $request->ip())
            ->where('created_at', '>=', now()->subHour())->count() >= 3) {
            return back()->withErrors(['contact_email' => 'Please wait before sending another request. An administrator can review your earlier request.']);
        }

        $recovery = AccessRecoveryRequest::create([
            'blacklisted_ip_id' => $block->id,
            'ip_address' => $request->ip(),
            'contact_email' => $validated['contact_email'],
            'message' => $validated['message'] ?? null,
        ]);

        AuditLogger::record('access_recovery_requested', 'medium', 'A blocked visitor requested an administrator review.', [
            'recovery_request_id' => $recovery->id,
            'blacklisted_ip_id' => $block->id,
        ], $request);

        return redirect()->route('access-help')->with('success', 'Your request was sent to the admin review page. Please do not send a password. Access is not restored until an administrator reviews the block or it expires.');
    }

    private function activeBlock(Request $request): ?BlacklistedIp
    {
        return BlacklistedIp::query()->effective()->where('ip_address', $request->ip())->first();
    }
}
