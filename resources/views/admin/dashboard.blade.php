@extends('layouts.app')
@section('title', 'Threat dashboard')
@section('head')
<link rel="stylesheet" href="{{ asset('css/admin-ui.css') }}?v={{ filemtime(public_path('css/admin-ui.css')) }}">
@endsection
@section('content')
@php
    $activeDeviceBlocks = (int) ($metrics['Active device/account blocks'] ?? 0);
    $activeIpBlocks = (int) ($metrics['Active blocked IPs'] ?? 0);
    $activeBlockCount = $activeDeviceBlocks + $activeIpBlocks;
    $needsReview = $unreviewedAlertCount + $unreviewedRecoveryCount;
    $riskTabSelected = request('tab') === 'risk';
    $severityCounts = $recentEvents->countBy('severity');
    $moreMetrics = [
        ['Transaction rollbacks', 'All time'],
        ['Completed challenges', 'All time'],
        ['Requests in last hour', 'Last 60 minutes'],
        ['Valid e-tickets', 'Current total'],
        ['Registered users', 'Current total'],
    ];
@endphp
<div class="tg-admin-page tg-admin-overview" data-tg-dashboard-live data-tg-data-url="{{ route('admin.dashboard.data') }}">
    <x-admin.page-header eyebrow="Administrator control plane" title="Threat dashboard" description="A focused overview of security activity. Detailed records remain available in the tabs and admin pages." />
    <nav class="tg-admin-page-tabs" role="tablist" aria-label="Dashboard sections">
        <button type="button" id="tg-overview-tab" role="tab" aria-controls="tg-overview-panel" aria-selected="{{ $riskTabSelected ? 'false' : 'true' }}" tabindex="{{ $riskTabSelected ? '-1' : '0' }}" data-tg-dashboard-tab="overview">Overview</button>
        <button type="button" id="tg-risk-tab" role="tab" aria-controls="tg-risk-panel" aria-selected="{{ $riskTabSelected ? 'true' : 'false' }}" tabindex="{{ $riskTabSelected ? '0' : '-1' }}" data-tg-dashboard-tab="risk">Risk assessments</button>
    </nav>

    <div id="tg-overview-panel" class="tg-admin-tab-panel" role="tabpanel" aria-labelledby="tg-overview-tab" @if($riskTabSelected) hidden @endif>
        <section class="tg-admin-overview-banner {{ $needsReview ? 'tg-admin-overview-banner--active' : '' }}" aria-label="Current security status">
            <div class="tg-admin-overview-status">
                <span data-tg-attention-badge><x-admin.severity-badge :level="$needsReview ? 'warning' : 'success'" :label="$needsReview ? 'Attention' : 'All clear'" /></span>
                <strong data-tg-attention-status aria-live="polite">{{ $needsReview ? number_format($needsReview).' items need attention' : 'No active alerts' }}</strong>
                <a href="{{ route('admin.alerts.index') }}">{{ $needsReview ? 'Review' : 'Alert history' }} →</a>
            </div>
            <div class="tg-admin-overview-controls">
                <label for="tg-dashboard-range">Time range</label>
                <select id="tg-dashboard-range" aria-describedby="tg-dashboard-range-note">
                    <option value="today" @selected(request('range') === 'today')>Today</option>
                    <option value="24h" @selected(!in_array(request('range'), ['today','7d'], true))>24h</option>
                    <option value="7d" @selected(request('range') === '7d')>7d</option>
                </select>
                <button type="button" class="tg-admin-refresh" data-tg-refresh>Refresh</button>
                <span class="tg-admin-timestamp" data-tg-updated>Updated {{ now()->format('d M, H:i') }}</span>
                <span class="tg-admin-timestamp tg-admin-connection" data-tg-connection hidden role="status">Connection lost, retrying…</span>
            </div>
        </section>
        <span id="tg-dashboard-range-note" class="tg-admin-overview-note">KPIs and chart update together for the selected range. Active blocks always means active now.</span>
        <div class="tg-admin-dashboard-skeleton" data-tg-dashboard-loading hidden aria-hidden="true"><span></span><span></span><span></span></div>

        <div class="tg-admin-overview-kpis" aria-label="Key security indicators">
            <x-admin.stat-card data-tg-kpi="active_blocks" label="Active blocks" :value="number_format($activeBlockCount)" context="Active now" trend="— vs yesterday" :breakdown="$activeDeviceBlocks.' device/account · '.$activeIpBlocks.' IP'" />
            <x-admin.stat-card data-tg-kpi="failed_logins" label="Failed logins" :value="number_format((int) ($metrics['Failed logins today'] ?? 0))" context="Today" trend="— vs yesterday" />
            <x-admin.stat-card data-tg-kpi="rate_limits" label="Rate-limit triggers" :value="number_format((int) ($metrics['Rate-limit triggers today'] ?? 0))" context="Today" trend="— vs yesterday" />
            <x-admin.stat-card data-tg-kpi="high_risk" label="High-risk assessments" :value="number_format((int) ($metrics['High-risk assessments today'] ?? 0))" context="Today" trend="— vs yesterday" />
        </div>
        <p class="tg-admin-overview-note" data-tg-comparison-note>Active-block history has no reliable snapshot. Other comparisons update after the live data loads.</p>

        <div class="tg-admin-overview-main">
            <section class="tg-admin-section" aria-labelledby="tg-chart-heading">
                <div class="tg-admin-section-heading"><div><h2 id="tg-chart-heading">Security events over time</h2><p data-tg-chart-summary aria-live="polite">Loading the selected time range…</p></div></div>
                    <div class="tg-admin-overview-chart" data-tg-chart>
                        <p class="tg-admin-chart-empty" data-tg-chart-empty hidden>No security events in the selected range.</p>
                        <svg viewBox="0 0 500 150" role="img" aria-labelledby="tg-chart-title">
                            <title id="tg-chart-title">Security events in the selected range</title>
                            <line class="grid" x1="0" y1="125" x2="500" y2="125"></line>
                            <line class="grid" x1="0" y1="65" x2="500" y2="65"></line>
                            <g data-tg-chart-series></g>
                        </svg>
                        <div class="tg-admin-overview-chart-labels"><span data-tg-chart-start></span><span data-tg-chart-end>Now</span></div>
                    </div>
                    <div class="tg-admin-overview-legend" aria-label="Severity in the selected range">
                        <span data-tg-mix="high">High/Critical {{ ($severityCounts['high'] ?? 0) + ($severityCounts['critical'] ?? 0) }}</span>
                        <span data-tg-mix="medium">Medium {{ $severityCounts['medium'] ?? 0 }}</span>
                        <span data-tg-mix="low">Low {{ ($severityCounts['low'] ?? 0) + ($severityCounts['info'] ?? 0) }}</span>
                    </div>
            </section>
            <section class="tg-admin-section" aria-labelledby="tg-attention-heading">
                <div class="tg-admin-section-heading"><div><h2 id="tg-attention-heading">Needs attention</h2><p>Failed-login blocks and recovery requiring a closer look.</p></div><a href="{{ route('admin.alerts.index') }}">View all</a></div>
                    <div class="tg-admin-attention-list" data-tg-attention-list>
                @if($activeBlockCount || $needsReview)
                        @if($activeBlockCount)
                            <article><div><strong>{{ $activeBlockCount }} active block(s)</strong><small>{{ $activeDeviceBlocks }} device/account · {{ $activeIpBlocks }} IP</small></div><a href="{{ route('admin.blacklist') }}">Review</a></article>
                        @endif
                        @if($unreviewedRecoveryCount)
                            <article><div><strong>{{ $unreviewedRecoveryCount }} recovery request(s)</strong><small>Awaiting admin review</small></div><a href="{{ route('admin.alerts.index') }}">Review</a></article>
                        @endif
                        @foreach($activeAlerts->take(3) as $alert)
                            <article>
                                <div><strong>{{ $alert->failed_attempts }} failed login attempt(s)</strong><small>{{ $alert->created_at->diffForHumans() }} · {{ $alert->securityBlock ? 'Device #'.$alert->securityBlock->security_device_id : ($alert->blacklistedIp?->ip_address ?? 'Unknown source') }}</small></div>
                                <a href="{{ $alert->securityBlock ? route('admin.blocks.show', $alert->securityBlock) : ($alert->blacklistedIp ? route('admin.blacklist.show', $alert->blacklistedIp) : route('admin.alerts.index')) }}">Review</a>
                            </article>
                        @endforeach
                @else
                    <x-admin.empty-state title="All clear" description="There are no active blocks or unreviewed alerts right now." />
                @endif
                    </div>
            </section>
        </div>

        <section class="tg-admin-section tg-admin-overview-table" aria-labelledby="tg-events-heading">
            <div class="tg-admin-section-heading">
                <div><h2 id="tg-events-heading">Recent security events</h2><p>High and medium severity first · up to 5 rows.</p></div>
                <div class="tg-admin-overview-actions"><button type="button" id="tg-events-toggle" aria-pressed="false">Show all loaded</button><a href="{{ route('admin.audit-logs') }}">View all →</a></div>
            </div>
                <x-admin.data-table label="Recent security events">
                    <thead><tr><th scope="col">Time</th><th scope="col">Source</th><th scope="col">Event</th><th scope="col">Severity</th></tr></thead>
                    <tbody data-tg-events-body>
                        @foreach($recentEvents as $event)
                            @php
                                $linkedBlockId = data_get($event->metadata, 'security_block_id');
                                $linkedIpBlockId = data_get($event->metadata, 'blacklisted_ip_id');
                            @endphp
                            <tr data-tg-overview-event data-tg-event-time="{{ $event->created_at->timestamp }}" data-tg-severity="{{ strtolower($event->severity ?? 'low') }}">
                                <td>{{ $event->created_at->format('d M, H:i') }}</td>
                                <td>{{ $event->ip_address ?? 'Unknown IP' }}@if($event->security_device_id)<small>Device #{{ $event->security_device_id }}</small>@endif</td>
                                <td><strong>{{ str_replace('_', ' ', data_get($event->metadata, 'rule_code') ?? $event->event_type) }}</strong>@if($linkedBlockId)<small><a href="{{ route('admin.blocks.show', $linkedBlockId) }}">Review block →</a></small>@elseif($linkedIpBlockId)<small><a href="{{ route('admin.blacklist.show', $linkedIpBlockId) }}">Review block →</a></small>@endif</td>
                                <td><x-admin.severity-badge :level="$event->severity ?? 'low'" /></td>
                            </tr>
                        @endforeach
                        <tr id="tg-events-empty" hidden><td colspan="4">No high or medium security events in the selected recent sample. Use “Show all loaded” or View all for more activity.</td></tr>
                    </tbody>
                </x-admin.data-table>
        </section>

        <details class="tg-admin-more">
            <summary>More metrics <span>Traffic, challenges, ticketing, and customer totals</span></summary>
            <div class="tg-admin-more-content">
                <div class="tg-admin-more-grid">
                    @foreach($moreMetrics as [$label, $context])
                        <x-admin.stat-card :label="$label" :value="number_format((int) ($metrics[$label] ?? 0))" :context="$context" :data-tg-more-metric="$label" />
                    @endforeach
                </div>
                <p class="tg-admin-overview-note">Detailed order history remains on the <a href="{{ route('admin.transactions') }}">Transactions page</a>. The <a href="{{ route('admin.audit-logs') }}">Audit log</a> remains in the navigation.</p>
            </div>
        </details>
    </div>

    <section id="tg-risk-panel" class="tg-admin-tab-panel" role="tabpanel" aria-labelledby="tg-risk-tab" @unless($riskTabSelected) hidden @endunless>
        <div class="tg-admin-section">
            <div class="tg-admin-section-heading"><div><h2>Risk assessments</h2><p>Filter the {{ $recentAssessments->count() }} latest assessments loaded on this page. This tab keeps the detailed view out of the overview.</p></div></div>
            <div class="tg-admin-risk-filters">
                <label>Search IP or endpoint<input type="search" id="tg-risk-search" placeholder="IP or endpoint"></label>
                <label>Risk level<select id="tg-risk-level"><option value="all">All levels</option><option value="critical">Critical</option><option value="high">High</option><option value="medium">Medium</option><option value="low">Low</option></select></label>
            </div>
            @if($recentAssessments->isNotEmpty())
                <x-admin.data-table label="Recent risk assessments">
                    <thead><tr><th scope="col">Time</th><th scope="col">Score</th><th scope="col">Risk</th><th scope="col">Action</th><th scope="col">Request</th><th scope="col">Signals</th></tr></thead>
                    <tbody>
                        @foreach($recentAssessments as $assessment)
                            <tr data-tg-risk-row data-tg-risk-level="{{ strtolower($assessment->risk_level ?? 'low') }}" data-tg-risk-search="{{ Str::lower($assessment->ip_address.' '.$assessment->endpoint) }}">
                                <td>{{ $assessment->created_at->format('d M, H:i:s') }}</td>
                                <td><strong>{{ $assessment->score }}/10</strong></td>
                                <td><x-admin.severity-badge :level="$assessment->risk_level ?? 'low'" /></td>
                                <td>{{ ucfirst($assessment->recommended_action) }}</td>
                                <td><strong>{{ $assessment->method }} {{ Str::limit($assessment->endpoint, 28) }}</strong><small>{{ $assessment->ip_address }} · {{ $assessment->user?->email ?? 'Guest' }}</small></td>
                                <td><small>{{ collect($assessment->signals ?? [])->pluck('description')->join(' ') ?: 'No elevated signals.' }}</small></td>
                            </tr>
                        @endforeach
                        <tr id="tg-risk-empty" hidden><td colspan="6">No recent risk assessments match these filters.</td></tr>
                    </tbody>
                </x-admin.data-table>
                <div class="tg-admin-risk-pagination">
                    <button type="button" id="tg-risk-previous">Previous</button>
                    <span id="tg-risk-page-label" role="status"></span>
                    <button type="button" id="tg-risk-next">Next</button>
                </div>
            @else
                <x-admin.empty-state title="No risk assessments yet" description="Assessments will appear here as the threat engine observes requests." />
            @endif
            <p class="tg-admin-overview-note">This tab previews the latest 10 records. <a href="{{ route('admin.risk-assessments') }}">Search and paginate the full risk history →</a></p>
        </div>
    </section>
</div>
@endsection
@push('scripts')
<script type="module" src="{{ asset('js/admin-dashboard-live.js') }}?v={{ filemtime(public_path('js/admin-dashboard-live.js')) }}"></script>
@endpush
