@extends('layouts.app')
@section('title', 'Pending allocations')
@section('body-class', 'ticketing-theme pending-page')
@section('content')
<div class="page-heading dark-page-heading">
    <div><p class="eyebrow">YOUR ACCOUNT</p><h1>Pending allocations</h1><p>Tickets held while you complete verification. An unfinished hold expires automatically and the stock returns to sale.</p></div>
    <a class="button secondary" href="{{ route('tickets.index') }}">View issued tickets</a>
</div>
<section class="pending-list" aria-label="Pending ticket allocations">
@forelse($holds as $hold)
    <article class="pending-card" data-expires-at="{{ $hold->expires_at->toIso8601String() }}">
        <div class="pending-card-top"><span class="pending-pill">● Pending verification</span><strong class="pending-clock" aria-live="off">--:-- remaining</strong></div>
        <h2>{{ count($hold->lines) === 1 ? $hold->lines[0]['item_name'] : count($hold->lines).' ticket categories' }}</h2>
        <p>{{ collect($hold->lines)->sum('quantity') }} ticket(s) · RM {{ number_format(collect($hold->lines)->sum(fn ($line) => ($line['unit_price'] * $line['quantity']) + ($line['seat_fee'] ?? 0)), 2) }}</p>
        <p class="pending-note">Each verification attempt lasts 30 seconds. You can retry while the 10-minute allocation is active. Payment is simulated; no e-ticket has been issued yet.</p>
        <div class="pending-actions">
            <form method="POST" action="{{ route('pending.retry', $hold) }}">@csrf<button class="button accent" type="submit">{{ $hold->challenge->expires_at->isPast() ? 'Retry verification' : 'Continue verification' }}</button></form>
            <form method="POST" action="{{ route('pending.cancel', $hold) }}">@csrf @method('DELETE')<button class="button secondary" type="submit">Release tickets</button></form>
        </div>
        <form class="pending-expire-form" method="POST" action="{{ route('pending.expire', $hold) }}">@csrf</form>
    </article>
@empty
    <div class="section-card empty-state dark-empty-state">
        <h2>No pending allocations</h2>
        <p>Your previous ticket hold may have expired. Your cart is still available, but seats and stock will be checked again when you start a new protected checkout.</p>
        <div class="pending-empty-actions">
            <a class="button accent" href="{{ route('cart.index') }}">Review cart and restart checkout</a>
            <a class="button secondary" href="{{ route('items.index') }}">Explore concerts</a>
        </div>
    </div>
@endforelse
</section>
@endsection
@push('scripts')
<script>
document.querySelectorAll('.pending-card').forEach(function (card) {
    const clock = card.querySelector('.pending-clock');
    const deadline = Date.parse(card.dataset.expiresAt);
    let submitted = false;
    function tick() {
        const seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
        clock.textContent = String(Math.floor(seconds / 60)).padStart(2, '0') + ':' + String(seconds % 60).padStart(2, '0') + ' remaining';
        if (seconds === 0 && !submitted) {
            submitted = true;
            card.querySelector('.pending-expire-form').submit();
        }
    }
    tick(); setInterval(tick, 1000);
});
</script>
@endpush
