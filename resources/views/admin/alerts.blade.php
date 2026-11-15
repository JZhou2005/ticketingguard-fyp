@extends('layouts.app')
@section('title', 'Admin security alerts')
@section('content')
<div class="page-heading"><div><p class="eyebrow">ACCESS REVIEW</p><h1>Security alerts</h1><p class="muted">Review blocked-IP recovery requests and automatic blocks. Contact details are user-entered and do not prove identity.</p></div><a class="button secondary" href="{{ route('admin.blacklist') }}">Full blacklist</a></div>
<div class="admin-notice">Allowing access removes the IP block, not the account password requirement. The next failed login starts a fresh attempt count; the old audit events remain available.</div>
<div class="admin-recovery-heading"><h2>Contact admin requests</h2><p class="muted">Submitted by blocked visitors. Check the IP audit before allowing access; email addresses and messages are unverified.</p></div>
<section class="admin-alert-list" aria-label="Access recovery requests">
@forelse($recoveryRequests as $recovery)
    @php
        $recoveryBlock = $recovery->blacklistedIp;
        $recoveryActive = $recoveryBlock && $recoveryBlock->is_active && $recoveryBlock->starts_at->isPast() && (! $recoveryBlock->ends_at || $recoveryBlock->ends_at->isFuture()) && ! $recovery->resolved_at;
    @endphp
    <article class="admin-alert-card {{ $recoveryActive ? 'active' : '' }}">
        <div class="admin-alert-main"><span class="severity {{ $recoveryActive ? 'high' : 'low' }}">{{ $recoveryActive ? 'Review requested' : 'Resolved / expired' }}</span><h2>{{ $recovery->ip_address }}</h2><p>Contact: <strong>{{ $recovery->contact_email }}</strong> <small>(unverified)</small></p>@if($recovery->message)<p class="recovery-message">{{ $recovery->message }}</p>@endif<small>{{ $recovery->created_at->format('d M Y, H:i:s') }} · {{ $recovery->reviewed_at ? 'Reviewed' : 'Unreviewed' }}</small></div>
        <div class="admin-alert-actions">
            @if($recoveryActive)<form method="POST" action="{{ route('admin.blacklist.destroy', $recoveryBlock) }}">@csrf @method('DELETE')<button class="button" type="submit">Allow access again</button></form>@endif
            @unless($recovery->reviewed_at)<form method="POST" action="{{ route('admin.alerts.recovery.acknowledge', $recovery) }}">@csrf<button class="button secondary" type="submit">Mark reviewed</button></form>@endunless
            <a href="{{ route('admin.audit-logs', ['ip_address' => $recovery->ip_address]) }}">View IP audit</a>
        </div>
    </article>
@empty
    <div class="section-card empty-state"><h2>No recovery requests yet</h2><p>When a blocked visitor contacts admin, the request appears here.</p></div>
@endforelse
</section>
<div class="pagination">{{ $recoveryRequests->links() }}</div>
<div class="admin-recovery-heading"><h2>Failed-login block alerts</h2></div>
<section class="admin-alert-list" aria-label="Security alerts">
@forelse($alerts as $alert)
    @php
        $block = $alert->blacklistedIp;
        $active = $block && $block->is_active && $block->starts_at->isPast() && (! $block->ends_at || $block->ends_at->isFuture()) && ! $alert->resolved_at;
    @endphp
    <article class="admin-alert-card {{ $active ? 'active' : '' }}">
        <div class="admin-alert-main"><span class="severity high">{{ $active ? 'Action available' : 'Resolved / expired' }}</span><h2>{{ $alert->failed_attempts }} failed logins · {{ $block?->ip_address ?? 'Deleted IP' }}</h2><p>Attempted email: <strong>{{ $alert->attempted_email ?? 'not recorded' }}</strong> <small>(unverified)</small></p><small>{{ $alert->created_at->format('d M Y, H:i:s') }} · {{ $alert->acknowledged_at ? 'Reviewed' : 'Unreviewed' }}</small></div>
        <div class="admin-alert-actions">
            @if($active)<form method="POST" action="{{ route('admin.blacklist.destroy', $block) }}">@csrf @method('DELETE')<button class="button" type="submit">Allow access again</button></form>@endif
            @unless($alert->acknowledged_at)<form method="POST" action="{{ route('admin.alerts.acknowledge', $alert) }}">@csrf<button class="button secondary" type="submit">Mark reviewed</button></form>@endunless
            @if($alert->attempted_email)<a href="{{ route('admin.users.index', ['search' => $alert->attempted_email]) }}">Search accounts</a>@endif
            @if($block)<a href="{{ route('admin.audit-logs', ['ip_address' => $block->ip_address]) }}">View IP audit</a>@endif
        </div>
    </article>
@empty
    <div class="section-card empty-state"><h2>No failed-login block alerts</h2><p>New alerts appear here when an IP is blocked after the configured number of failed login attempts.</p></div>
@endforelse
</section>
<div class="pagination">{{ $alerts->links() }}</div>
@endsection
