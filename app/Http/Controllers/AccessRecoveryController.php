<?php

namespace App\Http\Controllers;

use App\Models\AccessRecoveryRequest;
use App\Models\BlacklistedIp;
use App\Models\SecurityBlock;
use App\Services\AuditLogger;
use App\Services\ClientAddress;
use App\Services\IdentityBlocks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccessRecoveryController extends Controller
{
    public function __construct(private readonly IdentityBlocks $blocks) {}

    public function create(Request $request): View|RedirectResponse
    {
        $block = $this->activeBlock($request);
        if (! $block) {
            return redirect()->route('login')->with('success', 'Your access is not currently blocked. You can try signing in.');
        }

        return view('auth.access-recovery', compact('block'));
    }

    public function store(Request $request): RedirectResponse
    {
        $block = $this->activeBlock($request);
        if (! $block) {
            return redirect()->route('login')->with('success', 'Your access is not currently blocked. You can try signing in.');
        }

        $validated = $request->validate([
            'contact_email' => ['required', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:500'],
            'website' => ['nullable', 'size:0'],
        ]);

        $deviceId = $this->blocks->deviceId($request);
        $recent = AccessRecoveryRequest::query()->where('created_at', '>=', now()->subHour());
        $deviceId ? $recent->where('security_device_id', $deviceId)
            : $recent->where('ip_address', ClientAddress::ip($request));
        if ($recent->count() >= 3) {
            return back()->withErrors(['contact_email' => 'Please wait before sending another request. An administrator can review your earlier request.']);
        }

        $recovery = AccessRecoveryRequest::create([
            'blacklisted_ip_id' => $block instanceof BlacklistedIp ? $block->id : null,
            'security_block_id' => $block instanceof SecurityBlock ? $block->id : null,
            'security_device_id' => $deviceId,
            'ip_address' => ClientAddress::ip($request),
            'contact_email' => $validated['contact_email'],
            'message' => $validated['message'] ?? null,
        ]);

        AuditLogger::record('access_recovery_requested', 'medium', 'A blocked visitor requested an administrator review.', [
            'recovery_request_id' => $recovery->id,
            'blacklisted_ip_id' => $block instanceof BlacklistedIp ? $block->id : null,
            'security_block_id' => $block instanceof SecurityBlock ? $block->id : null,
        ], $request);

        return redirect()->route('access-help')->with('success', 'Your request was sent to the admin review page. Please do not send a password. Access is not restored until an administrator reviews the block or it expires.');
    }

    private function activeBlock(Request $request): BlacklistedIp|SecurityBlock|null
    {
        return $this->blocks->activeSubjectBlock($request) ?? $this->blocks->activeIpBlock($request);
    }
}
