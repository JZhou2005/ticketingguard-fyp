@extends('layouts.app')
@section('title', 'Access temporarily limited')
@section('content')
<div class="error-card access-limited-card"
     data-access-limited
     data-countdown-expires="{{ $retryAt?->toIso8601String() }}"
     data-retry-url="{{ $retryUrl ?? request()->getRequestUri() }}">
    <div class="error-code amber">429</div>
    <p class="eyebrow">REQUEST VELOCITY EXCEEDED</p>
    <h1>Access temporarily limited</h1>
    <p>Please wait before trying again. Repeated violations may temporarily limit this device or account; an IP-level block is reserved for abuse across multiple identities.</p>
    @if($retryAt)
        <p class="access-limited-countdown" role="timer" aria-live="off">
            Try again in <strong data-countdown>--:--:--</strong>
        </p>
        <p class="access-limited-expired" data-countdown-expired role="status" aria-live="polite" hidden>
            The waiting period has ended. You can try again now.
        </p>
        <button type="button" class="button access-limited-retry" data-retry-button hidden>Try again</button>
    @else
        <p class="access-limited-no-expiry" role="status">Contact an administrator for review.</p>
    @endif
    <dl>
        <dt>Retry guidance</dt><dd>Wait approximately {{ $retryAfter }} seconds</dd>
        <dt>Control</dt><dd>Endpoint-aware rate limiting</dd>
    </dl>
    @if($showRecoveryLink ?? true)
        <p class="muted">Think this is a mistake? You can ask an administrator to review your access. Never send your password.</p>
        <a class="button secondary" href="{{ route('access-help') }}">Contact admin for review</a>
    @endif
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/access-limited.js') }}?v={{ filemtime(public_path('js/access-limited.js')) }}"></script>
@endpush
