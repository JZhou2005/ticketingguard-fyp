@extends('layouts.app')
@section('title', 'Threat dashboard')
@section('content')
<div class="page-heading"><div><p class="eyebrow">ADMINISTRATOR CONTROL PLANE</p><h1>Threat dashboard</h1><p class="muted">Live summary generated from request, security-event, blacklist, and transaction records.</p></div><span class="live-badge"><i></i> Monitoring active</span></div>
<section class="section-card admin-dashboard-alerts"><div class="section-title"><div><p class="eyebrow">ADMIN NOTIFICATIONS</p><h2>Failed-login blocks <span class="admin-alert-count-inline">{{ $unreviewedAlertCount }} new</span></h2></div><a href="{{ route('admin.alerts.index') }}">Review all alerts</a></div>
    <p class="muted">Review device, account, and IP blocks. {{ $unreviewedRecoveryCount }} new recovery request(s). An entered email is not proof of the person behind the request.</p>
    <div class="dashboard-alert-grid">@forelse($activeAlerts as $alert)<article><span class="severity high">{{ $alert->acknowledged_at ? 'Reviewed' : 'New alert' }}</span><strong>{{ $alert->failed_attempts }} failed logins from {{ $alert->securityBlock ? 'device #'.$alert->securityBlock->security_device_id : ($alert->blacklistedIp?->ip_address ?? 'an unknown source') }}</strong><small>Attempted: {{ $alert->attempted_email ?? 'unknown' }} · {{ $alert->created_at->diffForHumans() }}</small><a href="{{ route('admin.alerts.index') }}">Review / allow access →</a></article>@empty<p>No active failed-login alerts.</p>@endforelse</div>
</section>
<section class="metric-grid">@foreach($metrics as $label => $value)<article><span>{{ $label }}</span><strong>{{ number_format($value) }}</strong><small>Database-derived metric</small></article>@endforeach</section>
<div class="two-columns">
<section class="section-card"><div class="section-title"><h2>Recent security events</h2><a href="{{ route('admin.audit-logs') }}">View all</a></div><div class="event-list">@forelse($recentEvents as $event)<article><span class="severity {{ $event->severity }}">{{ $event->severity }}</span><div><strong>{{ str_replace('_', ' ', $event->event_type) }}</strong><p>{{ $event->description }}</p><small>{{ $event->created_at->diffForHumans() }} · {{ $event->ip_address ?? 'unknown IP' }}</small></div></article>@empty<p>No events recorded yet.</p>@endforelse</div></section>
<section class="section-card"><div class="section-title"><h2>Recent transactions</h2><a href="{{ route('admin.transactions') }}">View all</a></div><div class="event-list">@forelse($recentOrders as $order)<article><span class="status {{ $order->status }}">{{ $order->status }}</span><div><strong>{{ $order->user->email }}</strong><p>RM {{ number_format($order->total, 2) }} · {{ Str::limit($order->reference, 16) }}</p><small>{{ $order->created_at->diffForHumans() }}</small></div></article>@empty<p>No transactions yet.</p>@endforelse</div></section>
</div>
<section class="section-card flush risk-panel">
    <div class="section-title risk-panel-heading">
        <div><p class="eyebrow">ADAPTIVE THREAT ENGINE</p><h2>Recent risk assessments</h2></div>
        <p class="muted">Scores combine login failures, request velocity, rate-limit history, and checkout bursts.</p>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Time</th><th>Score</th><th>Risk</th><th>Recommended action</th><th>Request</th><th>Detected signals</th></tr></thead>
            <tbody>
            @forelse($recentAssessments as $assessment)
                <tr>
                    <td>{{ $assessment->created_at->format('d M, H:i:s') }}</td>
                    <td><strong class="risk-score risk-{{ $assessment->risk_level }}">{{ $assessment->score }}/10</strong></td>
                    <td><span class="severity {{ $assessment->risk_level }}">{{ $assessment->risk_level }}</span></td>
                    <td><span class="risk-action">{{ $assessment->recommended_action }}</span></td>
                    <td><strong>{{ $assessment->method }} {{ Str::limit($assessment->endpoint, 28) }}</strong><small>{{ $assessment->ip_address }} · {{ $assessment->user?->email ?? 'Guest' }}</small></td>
                    <td><small>{{ collect($assessment->signals ?? [])->pluck('description')->join(' ') ?: 'No elevated signals.' }}</small></td>
                </tr>
            @empty
                <tr><td colspan="6">No adaptive assessments recorded yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
