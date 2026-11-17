<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlacklistedIp;
use App\Models\SecurityBlock;
use App\Services\AuditLogger;
use App\Services\AdminBlockEvidence;
use App\Services\IpAccessRestorer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BlacklistController extends Controller
{
    public function index(): View
    {
        return view('admin.blacklist', [
            'entries' => BlacklistedIp::latest()->paginate(20),
            'subjectBlocks' => SecurityBlock::query()
                ->orderByRaw('CASE WHEN released_at IS NULL AND blocked_until > ? THEN 0 ELSE 1 END', [now()])
                ->latest()->paginate(20, ['*'], 'block_page'),
        ]);
    }

    public function show(BlacklistedIp $blacklistedIp, AdminBlockEvidence $evidence): View
    {
        return view('admin.block-detail', [
            'ipBlock' => $blacklistedIp,
            'subjectBlock' => null,
            'ip' => $blacklistedIp->ip_address,
            'evidence' => $evidence->forIp($blacklistedIp->ip_address),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ip_address' => ['required', 'ip'],
            'reason' => ['required', 'string', 'max:255'],
            'risk_level' => ['required', 'in:low,medium,high,critical'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:43200'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        BlacklistedIp::updateOrCreate(['ip_address' => $validated['ip_address']], [
            'reason' => $validated['reason'],
            'risk_level' => $validated['risk_level'],
            'starts_at' => now(),
            'ends_at' => now()->addMinutes((int) $validated['duration_minutes']),
            'is_active' => true,
            'created_by' => $request->user()->id,
            'rule_code' => 'manual',
        ]);
        AuditLogger::record('blacklist_added', 'high', 'Administrator manually added an IP address to the blacklist.', [
            'target_ip' => $validated['ip_address'],
            'admin_note' => $validated['note'],
        ], $request);
        return back()->with('success', 'IP address added to the blacklist.');
    }

    public function destroy(Request $request, BlacklistedIp $blacklistedIp, IpAccessRestorer $restorer): RedirectResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'min:8', 'max:500']])['note'];
        $restorer->restore($blacklistedIp, 'admin', $request, $note);
        return back()->with('success', 'Access restored for this IP. New failed logins will start a fresh attempt count.');
    }

    public function extend(Request $request, BlacklistedIp $blacklistedIp): RedirectResponse
    {
        $data = $request->validate([
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $base = $blacklistedIp->ends_at?->isFuture() ? $blacklistedIp->ends_at : now();
        $blacklistedIp->update(['ends_at' => $base->copy()->addMinutes((int) $data['duration_minutes']), 'is_active' => true]);
        AuditLogger::record('ip_block_extended', 'high', 'Administrator extended an IP block.', [
            'target_ip' => $blacklistedIp->ip_address,
            'duration_minutes' => $data['duration_minutes'],
            'admin_note' => $data['note'],
        ], $request);
        return back()->with('success', 'IP block extended.');
    }
}
