@extends('layouts.app')
@section('title', 'Access temporarily limited')
@section('content')
<div class="error-card access-limited-card"
     data-access-limited
     data-countdown-expires="{{ $retryAt?->toIso8601String() }}"
     data-retry-url="{{ $retryUrl ?? request()->getRequestUri() }}">
    <div class="error-code amber">429</div>
    <p class="eyebrow">TEMPORARY ACCESS CONTROL</p>
    <h1>Access temporarily limited</h1>
    <p>{{ $reason }}</p>
    @if($retryAt)
        <p class="access-limited-countdown" role="timer" aria-live="off">
            Try again in <strong data-countdown>--:--:--</strong>
        </p>
        <p class="access-limited-expired" data-countdown-expired role="status" aria-live="polite" hidden>
            The block waiting period has ended. You can try again now.
        </p>
        <button type="button" class="button access-limited-retry" data-retry-button hidden>Try again</button>
    @else
        <p class="access-limited-no-expiry" role="status">Contact an administrator for review.</p>
    @endif
    <dl>
        @if($reference)<dt>Admin review reference</dt><dd>{{ $reference }}</dd>@endif
        <dt>Try again after</dt><dd>{{ $until?->format('d M Y, H:i:s') ?? 'an administrator reviews this block' }}</dd>
        @if($retryAfter)<dt>Retry guidance</dt><dd>Wait at least {{ $retryAfter }} seconds</dd>@endif
    </dl>
    <p class="muted">Think this is a mistake? You can ask an administrator to review your access. Never send your password.</p>
    <a class="button" href="{{ route('access-help') }}">Contact admin for review</a>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/access-limited.js') }}?v={{ filemtime(public_path('js/access-limited.js')) }}"></script>
@endpush
