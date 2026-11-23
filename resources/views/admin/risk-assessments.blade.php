@extends('layouts.app')
@section('title', 'Risk assessments')
@section('head')<link rel="stylesheet" href="{{ asset('css/admin-ui.css') }}?v={{ filemtime(public_path('css/admin-ui.css')) }}"><link rel="stylesheet" href="{{ asset('css/admin-remote-tables.css') }}?v={{ filemtime(public_path('css/admin-remote-tables.css')) }}">@endsection
@section('content')
<div data-tg-remote-table="risk">
    <div class="page-heading"><div><p class="eyebrow">THREAT MONITORING</p><h1>Risk assessments</h1><p class="muted">Search the complete history of risk decisions, not just the dashboard sample.</p></div><a class="button secondary" href="{{ route('admin.dashboard', ['tab' => 'risk']) }}">Back to dashboard</a></div>
    <form class="filter-bar" method="GET" data-tg-table-filters>
        <label>IP or endpoint<input type="search" name="search" value="{{ request('search') }}" placeholder="Search IP or endpoint"></label>
        <label>Risk level<select name="level"><option value="">All levels</option>@foreach(['low','medium','high','critical'] as $level)<option value="{{ $level }}" @selected(request('level') === $level)>{{ ucfirst($level) }}</option>@endforeach</select></label>
        <label>Action<select name="action"><option value="">All actions</option>@foreach(['allow','monitor','throttle','challenge','block'] as $action)<option value="{{ $action }}" @selected(request('action') === $action)>{{ ucfirst($action) }}</option>@endforeach</select></label>
        <label>Sort<select name="sort"><option value="newest" @selected(request('sort','newest') === 'newest')>Newest</option><option value="oldest" @selected(request('sort') === 'oldest')>Oldest</option><option value="score" @selected(request('sort') === 'score')>Highest score</option></select></label>
        <button class="button small">Apply filters</button><a href="{{ route('admin.risk-assessments') }}" data-tg-clear>Clear</a>
    </form>
    <p class="tg-admin-table-status" data-tg-table-status role="status" aria-live="polite">{{ number_format($assessments->total()) }} assessment(s)</p>
    <div class="tg-admin-table-skeleton" data-tg-loading hidden aria-hidden="true"><span></span><span></span><span></span></div>
    <section class="section-card flush"><div class="table-wrap"><table><thead><tr><th>Time</th><th>Score</th><th>Risk</th><th>Action</th><th>Request</th><th>Signals</th></tr></thead><tbody data-tg-risk-body>
        @forelse($assessments as $assessment)
            <tr><td>{{ $assessment->created_at->format('d M, H:i:s') }}</td><td><strong>{{ $assessment->score }}/10</strong></td><td><span class="severity {{ $assessment->risk_level }}">{{ ucfirst($assessment->risk_level) }}</span></td><td>{{ ucfirst($assessment->recommended_action) }}</td><td><strong>{{ $assessment->method }} {{ Str::limit($assessment->endpoint, 48) }}</strong><small>{{ $assessment->ip_address }} · {{ $assessment->user?->email ?? 'Guest' }}</small></td><td>{{ collect($assessment->signals ?? [])->pluck('description')->join(' ') ?: 'No elevated signals.' }}</td></tr>
        @empty<tr><td colspan="6">No risk assessments match these filters.</td></tr>
        @endforelse
    </tbody></table></div><div class="pagination" data-tg-pager="risk">{{ $assessments->links() }}</div></section>
</div>
@endsection
@push('scripts')<script type="module" src="{{ asset('js/admin-remote-tables.js') }}?v={{ filemtime(public_path('js/admin-remote-tables.js')) }}"></script>@endpush
