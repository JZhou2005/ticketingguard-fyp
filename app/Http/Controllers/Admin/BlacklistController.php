<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlacklistedIp;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BlacklistController extends Controller
{
    public function index(): View
    {
        return view('admin.blacklist', ['entries' => BlacklistedIp::latest()->paginate(20)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ip_address' => ['required', 'ip'],
            'reason' => ['required', 'string', 'max:255'],
            'risk_level' => ['required', 'in:low,medium,high,critical'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:43200'],
        ]);
        BlacklistedIp::updateOrCreate(['ip_address' => $validated['ip_address']], [
            'reason' => $validated['reason'],
            'risk_level' => $validated['risk_level'],
            'starts_at' => now(),
            'ends_at' => now()->addMinutes($validated['duration_minutes']),
            'is_active' => true,
            'created_by' => $request->user()->id,
        ]);
        AuditLogger::record('blacklist_added', 'high', 'Administrator manually added an IP address to the blacklist.', [
            'target_ip' => $validated['ip_address'],
        ], $request);
        return back()->with('success', 'IP address added to the blacklist.');
    }

    public function destroy(Request $request, BlacklistedIp $blacklistedIp): RedirectResponse
    {
        $blacklistedIp->update(['is_active' => false, 'ends_at' => now()]);
        AuditLogger::record('blacklist_removed', 'medium', 'Administrator deactivated a blacklist entry.', [
            'target_ip' => $blacklistedIp->ip_address,
        ], $request);
        return back()->with('success', 'Blacklist entry deactivated.');
    }
}
