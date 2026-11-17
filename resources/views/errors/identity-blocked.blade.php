@extends('layouts.app')
@section('title', 'Access temporarily limited')
@section('content')
<div class="error-card">
    <div class="error-code amber">429</div>
    <p class="eyebrow">TEMPORARY ACCESS CONTROL</p>
    <h1>Access temporarily limited</h1>
    <p>{{ $reason }}</p>
    <dl>
        @if($reference)<dt>Admin review reference</dt><dd>{{ $reference }}</dd>@endif
        <dt>Try again after</dt><dd>{{ $until?->format('d M Y, H:i:s') ?? 'an administrator reviews this block' }}</dd>
        <dt>Retry guidance</dt><dd>Wait at least {{ $retryAfter }} seconds</dd>
    </dl>
    <p class="muted">Think this is a mistake? You can ask an administrator to review your access. Never send your password.</p>
    <a class="button" href="{{ route('access-help') }}">Contact admin for review</a>
</div>
@endsection
