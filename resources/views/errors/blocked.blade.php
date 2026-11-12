@extends('layouts.app')
@section('title', 'Request blocked')
@section('content')
<div class="error-card"><div class="error-code">403</div><p class="eyebrow">THREAT CONTROL ENFORCED</p><h1>This request has been blocked</h1><p>Your IP address is on the active blacklist.</p><dl><dt>Reason</dt><dd>{{ $blacklist->reason }}</dd><dt>Block ends</dt><dd>{{ $blacklist->ends_at?->format('d M Y, H:i:s') ?? 'Administrator removal required' }}</dd></dl><p class="muted">The blocked request has been recorded in the forensic audit log.</p></div>
@endsection
