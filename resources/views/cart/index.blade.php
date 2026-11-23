@extends('layouts.app')
@section('title', 'Protected Checkout')
@section('body-class', 'ticketing-theme cart-page')
@section('content')
@php
    $seatLines = $cartItems->filter(fn ($cartItem) => ($seatStates[$cartItem->id]['mode'] ?? 'none') !== 'none')->values();
    $hasSeatLines = $seatLines->isNotEmpty();
    $selectedSeatSummary = $seatLines->flatMap(fn ($cartItem) => ($seatStates[$cartItem->id]['mode'] ?? 'none') === 'manual'
        ? collect($seatStates[$cartItem->id]['locations'] ?? [])->map(fn (array $location): string => 'Section '.($location['section'] ?? '—').' · Row '.($location['row'] ?? '—').' · Seat '.($location['seat'] ?? '—'))
        : [])->values()->implode(' | ');
    $selectedSeatLabels = $seatLines->flatMap(fn ($cartItem) => ($seatStates[$cartItem->id]['mode'] ?? 'none') === 'manual'
        ? ($seatStates[$cartItem->id]['selected'] ?? []) : [])->values()->implode(', ');
@endphp
<div class="page-heading dark-page-heading">
    <div><p class="eyebrow">DIRECT CHECKOUT GATEWAY</p><h1>Review &amp; complete allocation</h1><p>Choose your seats here, then continue to the protected payment step.</p></div>
    <a class="button secondary" href="{{ route('items.index') }}">← Add another allocation</a>
</div>

@if($cartItems->isEmpty())
    <section class="section-card empty-state dark-empty-state"><h2>Your cart is empty</h2><p>Choose a live tour and ticket tier to begin the protected checkout demonstration.</p><a class="button accent" href="{{ route('items.index') }}">Browse world tours</a></section>
@else
    @if($pendingHold)
        <div class="alert info"><strong>Tickets are pending verification.</strong> Your selection is held until {{ $pendingHold->expires_at->format('H:i') }}. <a href="{{ route('pending.index') }}">Continue or release the pending allocation</a>.</div>
    @endif
    @if($needsSeats)
        <div class="cart-seat-needed-alert" role="alert"><strong>Choose seats before payment.</strong> One or more reserved tickets still needs a seat decision. <a href="#choose-seats">Go to seat selection</a>.</div>
    @endif

    <div class="protected-checkout-layout">
        <div class="cart-left-column">
            <section class="cart-review-panel">
                <div class="panel-heading"><span>01</span><div><p class="eyebrow">YOUR ALLOCATIONS</p><h2>Selected tickets</h2></div></div>
                <div class="cart-allocation-list">
                @foreach($cartItems as $cartItem)
                    @php($itemLimit = $limits[$cartItem->item_id])
                    @php($state = $seatStates[$cartItem->id] ?? ['mode' => 'none', 'selected' => []])
                    @php($seatMode = $state['mode'])
                    @php($hasManualSeats = $seatMode === 'manual' && count($state['selected']) === (int) $cartItem->quantity)
                    @php($seatFee = $hasManualSeats ? count($state['locations'] ?: $state['selected']) * (float) $cartItem->item->ticketCategory?->seat_selection_fee : 0)
                    @php($lineTotal = ($cartItem->quantity * (float) $cartItem->item->price) + $seatFee)
                    @php($isSeated = $seatMode !== 'none')
                    <article class="cart-allocation-item">
                        <div class="cart-event-thumb"><img src="{{ $cartItem->item->ticketCategory?->event?->image_url }}" alt=""></div>
                        <div class="cart-allocation-copy">
                            <small>{{ $cartItem->item->ticketCategory?->event?->title }}</small>
                            <strong>{{ $cartItem->item->ticketCategory?->name ?? $cartItem->item->name }}</strong>
                            <span>RM {{ number_format($cartItem->item->price, 2) }} each · {{ number_format($cartItem->item->stock) }} quota remaining</span>
                            <span>Account limit {{ $itemLimit['limit'] }} · {{ $itemLimit['purchased'] }} previously purchased</span>
                            @if($seatMode === 'manual')<span class="cart-seat-summary is-ready">✓ {{ collect($state['locations'] ?? [])->map(fn (array $location): string => 'Section '.($location['section'] ?? '—').' · Row '.($location['row'] ?? '—').' · Seat '.($location['seat'] ?? '—'))->implode(' | ') }} · + RM {{ number_format($seatFee, 2) }}</span>
                            @elseif($seatMode === 'auto')<span class="cart-seat-summary is-auto">Seats will be assigned together · no seat-choice fee</span>
                            @elseif($isSeated)<span class="cart-seat-summary is-needed">Seats still need to be chosen below</span>
                            @else<span class="cart-seat-summary">Standing/general admission · no individual seat</span>@endif
                        </div>
                        @unless($pendingHold)<form class="cart-quantity-form" data-quantity-form data-has-seat-state="{{ $isSeated ? '1' : '0' }}" action="{{ route('cart.update', $cartItem) }}" method="POST">
                            @csrf @method('PATCH')
                            <label>Qty<input type="number" name="quantity" min="1" max="{{ max(1, min($cartItem->item->stock, $itemLimit['remaining'])) }}" value="{{ $cartItem->quantity }}"></label>
                            <button class="link-button" type="submit">Update</button>
                        </form>@endunless
                        <div class="cart-line-total">RM {{ number_format($lineTotal, 2) }}</div>
                        @unless($pendingHold)<form action="{{ route('cart.destroy', $cartItem) }}" method="POST">@csrf @method('DELETE')<button class="link-button danger-text" type="submit">Remove</button></form>@endunless
                    </article>
                @endforeach
                </div>

                <div class="telemetry-block cart-telemetry">
                    <h2>Live behavioural telemetry stream</h2>
                    <code>Points: <span id="telemetry-points">0</span> | Mean jitter: <span id="telemetry-jitter">0.000</span> | Headless: <span id="telemetry-headless">false</span></code>
                </div>
                <div class="security-pipeline-preview"><span>Session analysis</span><i>→</i><span>Seat decision</span><i>→</i><span>Inventory lock</span><i>→</i><span>QR ticket</span></div>
            </section>

            @if($hasSeatLines)
                <section class="cart-seat-selection-panel" id="choose-seats" aria-labelledby="choose-seats-heading">
                    <div class="panel-heading"><span>02</span><div><p class="eyebrow">SEAT SELECTION</p><h2 id="choose-seats-heading">Choose your seats</h2><p class="cart-panel-intro">Select each reserved ticket here. Seats are only locked when protected checkout begins.</p></div></div>
                    @if($seatLines->count() > 1)
                        <nav class="cart-seat-line-tabs" data-seat-line-tabs aria-label="Reserved ticket lines">
                            @foreach($seatLines as $index => $seatLine)
                                @php($lineState = $seatStates[$seatLine->id])
                                <button type="button" class="cart-seat-line-tab {{ $index === 0 ? 'is-active' : '' }}" data-seat-line-tab="{{ $seatLine->id }}" aria-selected="{{ $index === 0 ? 'true' : 'false' }}">
                                    <strong>{{ $seatLine->item->ticketCategory?->name ?? $seatLine->item->name }}</strong>
                                    <small>{{ $lineState['mode'] === 'manual' ? 'Seats selected' : ($lineState['mode'] === 'auto' ? 'Auto assignment' : 'Needs seats') }}</small>
                                </button>
                            @endforeach
                        </nav>
                    @endif
                    <div class="cart-seat-picker-list">
                        @foreach($seatLines as $index => $cartItem)
                            <div class="cart-seat-line-panel" data-seat-line-panel="{{ $cartItem->id }}" @if($index !== 0 && $seatLines->count() > 1) hidden @endif>
                                @include('components.cart-seat-picker', ['cartItem' => $cartItem, 'seatMaps' => $seatMaps, 'seatStates' => $seatStates])
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        <section class="payment-allocation-panel">
            <div class="panel-heading"><span>03</span><div><p class="eyebrow">PAYMENT CONTINUATION DEMO</p><h2>Purchase &amp; ticket allocation</h2></div></div>
            <div class="customer-fields">
                <label>Full name<input type="text" value="{{ auth()->user()->name }}" readonly></label>
                <label>Email address<input type="email" value="{{ auth()->user()->email }}" readonly></label>
            </div>

            @if($pendingHold)
                <a class="button accent" href="{{ route('pending.index') }}">Continue pending verification</a>
            @else
                <form id="checkout-form" action="{{ route('checkout.process') }}" method="POST" class="protected-checkout-form">
                    @csrf
                    <input type="hidden" name="telemetry_payload" id="telemetry-payload" value="">
                    <fieldset class="payment-box">
                        <legend>Select payment gateway</legend>
                        <div class="payment-methods">
                            <label><input type="radio" name="payment_method" value="tng" @checked(session('pending_payment_method', 'tng') === 'tng')> TNG eWallet</label>
                            <label><input type="radio" name="payment_method" value="boost" @checked(session('pending_payment_method') === 'boost')> Boost eWallet</label>
                            <label><input type="radio" name="payment_method" value="public_bank_fpx" @checked(session('pending_payment_method') === 'public_bank_fpx')> Public Bank via FPX</label>
                            <label><input type="radio" name="payment_method" value="card" @checked(session('pending_payment_method') === 'card')> Credit / Debit Card</label>
                        </div>
                        <div id="wallet-payment" class="payment-simulator active">
                            <p id="wallet-instruction">Scan the simulated DuitNow QR with your selected eWallet</p>
                            <div id="payment-qrcode" data-value="TICKETINGGUARD-DEMO|RM{{ number_format($total, 2, '.', '') }}|{{ auth()->id() }}"></div>
                            <code>Ref: TG-DEMO-{{ now()->format('Ymd') }}-{{ auth()->id() }}</code>
                        </div>
                        <div id="fpx-payment" class="payment-simulator">
                            <p><strong>Public Bank FPX</strong></p>
                            <p>Open the official Public Bank FPX page, then return to this tab to continue the TicketingGuard demonstration.</p>
                            <a class="button secondary payment-external-link" href="{{ config('services.public_bank.fpx_info_url') }}" target="_blank" rel="noopener noreferrer">Open official Public Bank FPX page</a>
                            <small>No banking credentials or real payment are collected by this FYP prototype.</small>
                        </div>
                        <div id="card-payment" class="payment-simulator">
                            <label>Demo card number<input type="text" value="4111 1111 1111 1111" readonly></label>
                            <p>No external payment request is sent and no real charge is made.</p>
                        </div>
                    </fieldset>
                    <label class="simulation-switch compact" for="demo-challenge"><input id="demo-challenge" type="checkbox" name="demo_challenge" value="1" @checked(session('force_demo_challenge'))><span><strong>Force adaptive movement challenge</strong><small>Enable this to demonstrate elevated-risk verification.</small></span></label>
                    @if(session('security_challenge_passed_id'))<p class="verification-ready">✓ Verification passed. This checkout can continue.</p>@endif
                    <label class="simulation-switch compact" for="toggle-headless-demo"><input id="toggle-headless-demo" type="checkbox"><span><strong>Simulate headless bot</strong><small>Demo-only telemetry toggle; the server still decides whether to allow or challenge checkout.</small></span></label>
                    <div class="risk-simulator" data-risk-simulator><span>Live adaptive risk simulator</span><strong data-risk-score>0/10</strong><b data-risk-action>ALLOW</b></div>
                    <button id="tg-run-bot-attack" class="button secondary" type="button">Run 1-click bot demonstration</button>
                    <div class="checkout-total"><div><span>Order total</span><small class="checkout-seat-summary" aria-live="polite">@if($selectedSeatSummary) Selected seats: {{ $selectedSeatLabels }} · Locations: {{ $selectedSeatSummary }} @elseif($hasSeatLines) Seats will be assigned automatically within the selected category after checkout confirmation @else No reserved seat — entry uses the configured standing/general-admission area @endif</small></div><strong>RM {{ number_format($total, 2) }}</strong></div>
                    @if($needsSeats)<p class="checkout-seat-gate">Choose or confirm every reserved seat above before continuing to payment. <a href="#choose-seats">Review seat selection</a></p>@endif
                    <button class="button accent checkout-submit" type="submit" @disabled($needsSeats)>{{ $needsSeats ? 'Choose seats to continue' : 'Return and continue demo checkout' }}</button>
                    <p class="payment-disclaimer">FYP demonstration only. Public Bank FPX is represented by an official-page handoff; no real financial transaction occurs.</p>
                </form>
            @endif
        </section>
    </div>
@endif
@endsection
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script src="{{ asset('js/telemetry.js') }}?v={{ filemtime(public_path('js/telemetry.js')) }}"></script>
<script src="{{ asset('js/cart-seat-picker.js') }}?v={{ filemtime(public_path('js/cart-seat-picker.js')) }}"></script>
<script>
    const paymentQr = document.getElementById('payment-qrcode');
    if (window.QRCode && paymentQr) new QRCode(paymentQr, { text: paymentQr.dataset.value, width: 176, height: 176, colorDark: '#07101f', colorLight: '#ffffff' });
    function updatePaymentView() {
        const selected = document.querySelector('input[name="payment_method"]:checked')?.value;
        document.getElementById('wallet-payment')?.classList.toggle('active', selected === 'tng' || selected === 'boost');
        document.getElementById('fpx-payment')?.classList.toggle('active', selected === 'fpx' || selected === 'public_bank_fpx');
        document.getElementById('card-payment')?.classList.toggle('active', selected === 'card');
        const instruction = document.getElementById('wallet-instruction');
        if (instruction) instruction.textContent = selected === 'boost' ? 'Scan the simulated DuitNow QR with Boost eWallet' : 'Scan the simulated DuitNow QR with TNG eWallet';
    }
    document.querySelectorAll('input[name="payment_method"]').forEach(input => input.addEventListener('change', updatePaymentView));
    updatePaymentView();
</script>
@endpush
