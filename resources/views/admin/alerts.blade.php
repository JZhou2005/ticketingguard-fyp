@extends('layouts.app')
@section('title', 'Admin security alerts')
@section('content')
<div class="page-heading"><div><p class="eyebrow">ACCESS REVIEW</p><h1>Security alerts</h1><p class="muted">Review device, account, and IP blocks. Contact details are user-entered and do not prove identity.</p></div><a class="button secondary" href="{{ route('admin.blacklist') }}">All blocks</a></div>
<div class="admin-notice">Review the evidence before changing a block. Every admin decision requires a note and is recorded in the audit log.</div>
<div class="admin-recovery-heading"><h2>Contact admin requests</h2></div>
<section class="admin-alert-list" aria-label="Access recovery requests">
@forelse($recoveryRequests as $recovery)
    @php
        $ipBlock = $recovery->blacklistedIp;
        $subjectBlock = $recovery->securityBlock;
        $active = ! $recovery->resolved_at && (($ipBlock && $ipBlock->is_active && $ipBlock->starts_at->isPast() && (! $ipBlock->ends_at || $ipBlock->ends_at->isFuture())) || ($subjectBlock && ! $subjectBlock->released_at && $subjectBlock->blocked_until->isFuture()));
    @endphp
    <article class="admin-alert-card {{ $active ? 'active' : '' }}">
        <div class="admin-alert-main"><span class="severity {{ $active ? 'high' : 'low' }}">{{ $active ? 'Review requested' : 'Resolved / expired' }}</span><h2>{{ $recovery->ip_address }} · {{ $subjectBlock?->scope ?? 'IP' }}</h2><p>Contact: <strong>{{ $recovery->contact_email }}</strong> <small>(unverified)</small></p>@if($recovery->message)<p class="recovery-message">{{ $recovery->message }}</p>@endif<small>{{ $recovery->created_at->format('d M Y, H:i:s') }} · {{ $recovery->reviewed_at ? 'Reviewed' : 'Unreviewed' }}</small></div>
        <div class="admin-alert-actions">@if($subjectBlock)<a href="{{ route('admin.blocks.show', $subjectBlock) }}">Review block and decide</a>@elseif($ipBlock)<a href="{{ route('admin.blacklist.show', $ipBlock) }}">Review block and decide</a>@endif @unless($recovery->reviewed_at)<form method="POST" action="{{ route('admin.alerts.recovery.acknowledge', $recovery) }}">@csrf<button class="button secondary" type="submit">Mark reviewed</button></form>@endunless<a href="{{ route('admin.audit-logs', ['ip_address' => $recovery->ip_address]) }}">View IP audit</a></div>
    </article>
@empty
    <div class="section-card empty-state"><h2>No recovery requests yet</h2></div>
@endforelse
</section>
<div class="pagination">{{ $recoveryRequests->links() }}</div>
<div class="admin-recovery-heading"><h2>Failed-login block alerts</h2></div>
<section class="admin-alert-list" aria-label="Security alerts">
@forelse($alerts as $alert)
    @php
        $ipBlock = $alert->blacklistedIp;
        $subjectBlock = $alert->securityBlock;
        $active = ! $alert->resolved_at && (($ipBlock && $ipBlock->is_active && $ipBlock->starts_at->isPast() && (! $ipBlock->ends_at || $ipBlock->ends_at->isFuture())) || ($subjectBlock && ! $subjectBlock->released_at && $subjectBlock->blocked_until->isFuture()));
    @endphp
    <article class="admin-alert-card {{ $active ? 'active' : '' }}">
        <div class="admin-alert-main"><span class="severity high">{{ $active ? 'Action available' : 'Resolved / expired' }}</span><h2>{{ $alert->failed_attempts }} failed logins · {{ $subjectBlock ? 'Device #'.$subjectBlock->security_device_id : ($ipBlock?->ip_address ?? 'Legacy block') }}</h2><p>Attempted email: <strong>{{ $alert->attempted_email ?? 'not recorded' }}</strong> <small>(unverified)</small></p><small>{{ $alert->created_at->format('d M Y, H:i:s') }} · {{ $alert->acknowledged_at ? 'Reviewed' : 'Unreviewed' }}</small></div>
        <div class="admin-alert-actions">@if($subjectBlock)<a href="{{ route('admin.blocks.show', $subjectBlock) }}">Review block and decide</a>@elseif($ipBlock)<a href="{{ route('admin.blacklist.show', $ipBlock) }}">Review block and decide</a>@endif @unless($alert->acknowledged_at)<form method="POST" action="{{ route('admin.alerts.acknowledge', $alert) }}">@csrf<button class="button secondary" type="submit">Mark reviewed</button></form>@endunless @if($alert->attempted_email)<a href="{{ route('admin.users.index', ['search' => $alert->attempted_email]) }}">Search accounts</a>@endif</div>
    </article>
@empty
    <div class="section-card empty-state"><h2>No failed-login block alerts</h2></div>
@endforelse
</section>
<div class="pagination">{{ $alerts->links() }}</div>
@endsection
