@extends('layouts.app')
@section('title', 'Too many requests')
@section('content')
<div class="error-card"><div class="error-code amber">429</div><p class="eyebrow">REQUEST VELOCITY EXCEEDED</p><h1>Too many attempts</h1><p>Please wait before trying again. Repeated violations may temporarily limit this device or account; an IP-level block is reserved for abuse across multiple identities.</p><dl><dt>Retry guidance</dt><dd>Wait approximately {{ $retryAfter }} seconds</dd><dt>Control</dt><dd>Endpoint-aware rate limiting</dd></dl></div>
@endsection
