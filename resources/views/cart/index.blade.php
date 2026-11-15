@extends('layouts.app')
@section('title', 'Protected Checkout')
@section('body-class', 'ticketing-theme cart-page')
@section('content')
<div class="page-heading dark-page-heading">
    <div><p class="eyebrow">DIRECT CHECKOUT GATEWAY</p><h1>Review & complete allocation</h1><p>Inventory, account limits and risk signals are checked again before any ticket is issued.</p></div>
    <a class="button secondary" href="{{ route('items.index') }}">← Add another allocation</a>
</div>

@if($cartItems->isEmpty())
    <section class="section-card empty-state dark-empty-state"><h2>Your cart is empty</h2><p>Choose a live tour and ticket tier to begin the protected checkout demonstration.</p><a class="button accent" href="{{ route('items.index') }}">Browse world tours</a></section>
@else
@if($pendingHold)
    <div class="alert info"><strong>Tickets are pending verification.</strong> Your selection is held until {{ $pendingHold->expires_at->format('H:i') }}. <a href="{{ route('pending.index') }}">Continue or release the pending allocation</a>.</div>
@endif
<div class="protected-checkout-layout">
    <section class="cart-review-panel">
        <div class="panel-heading"><span>01</span><div><p class="eyebrow">YOUR ALLOCATIONS</p><h2>Selected tickets</h2></div></div>
        <div class="cart-allocation-list">
        @foreach($cartItems as $cartItem)
            @php($itemLimit = $limits[$cartItem->item_id])
            <article class="cart-allocation-item">
                <div class="cart-event-thumb"><img src="{{ $cartItem->item->ticketCategory?->event?->image_url }}" alt=""></div>
                <div class="cart-allocation-copy">
                    <small>{{ $cartItem->item->ticketCategory?->event?->title }}</small>
                    <strong>{{ $cartItem->item->ticketCategory?->name ?? $cartItem->item->name }}</strong>
                    <span>RM {{ number_format($cartItem->item->price, 2) }} each · {{ number_format($cartItem->item->stock) }} quota remaining</span>
                    <span>Account limit {{ $itemLimit['limit'] }} · {{ $itemLimit['purchased'] }} previously purchased</span>
                </div>
                @unless($pendingHold)<form class="cart-quantity-form" action="{{ route('cart.update', $cartItem) }}" method="POST">
                    @csrf @method('PATCH')
                    <label>Qty<input type="number" name="quantity" min="1" max="{{ max(1, min($cartItem->item->stock, $itemLimit['remaining'])) }}" value="{{ $cartItem->quantity }}"></label>
                    <button class="link-button" type="submit">Update</button>
                </form>@endunless
                <div class="cart-line-total">RM {{ number_format($cartItem->quantity * $cartItem->item->price, 2) }}</div>
                @unless($pendingHold)<form action="{{ route('cart.destroy', $cartItem) }}" method="POST">@csrf @method('DELETE')<button class="link-button danger-text" type="submit">Remove</button></form>@endunless
            </article>
        @endforeach
        </div>

        <div class="telemetry-block cart-telemetry">
            <h2>Live behavioural telemetry stream</h2>
            <code>Points: <span id="telemetry-points">0</span> | Mean jitter: <span id="telemetry-jitter">0.000</span> | Headless: <span id="telemetry-headless">false</span></code>
        </div>

        <div class="security-pipeline-preview">
            <span>Session analysis</span><i>→</i><span>Adaptive challenge</span><i>→</i><span>Inventory lock</span><i>→</i><span>QR ticket</span>
        </div>
    </section>

    <section class="payment-allocation-panel">
        <div class="panel-heading"><span>02</span><div><p class="eyebrow">PAYMENT SIMULATION</p><h2>Purchase & ticket allocation</h2></div></div>

        <div class="customer-fields">
            <label>Full name<input type="text" value="{{ auth()->user()->name }}" readonly></label>
            <label>Email address<input type="email" value="{{ auth()->user()->email }}" readonly></label>
        </div>

        @if($pendingHold)<a class="button accent" href="{{ route('pending.index') }}">Continue pending verification</a>@else
        <form id="checkout-form" action="{{ route('checkout.process') }}" method="POST" class="protected-checkout-form">
            @csrf
            <input type="hidden" name="telemetry_payload" id="telemetry-payload" value="">
            <fieldset class="payment-box">
                <legend>Select payment gateway</legend>
                <div class="payment-methods">
                    <label><input type="radio" name="payment_method" value="tng" @checked(session('pending_payment_method', 'tng') === 'tng')> TNG eWallet</label>
                    <label><input type="radio" name="payment_method" value="boost" @checked(session('pending_payment_method') === 'boost')> Boost eWallet</label>
                    <label><input type="radio" name="payment_method" value="fpx" @checked(session('pending_payment_method') === 'fpx')> FPX Online Banking</label>
                    <label><input type="radio" name="payment_method" value="card" @checked(session('pending_payment_method') === 'card')> Credit / Debit Card</label>
                </div>

                <div id="wallet-payment" class="payment-simulator active">
                    <p id="wallet-instruction">Scan the simulated DuitNow QR with your selected eWallet</p>
                    <div id="payment-qrcode" data-value="TICKETINGGUARD-DEMO|RM{{ number_format($total, 2, '.', '') }}|{{ auth()->id() }}"></div>
                    <code>Ref: TG-DEMO-{{ now()->format('Ymd') }}-{{ auth()->id() }}</code>
                </div>
                <div id="fpx-payment" class="payment-simulator">
                    <label>Simulation bank<select><option>Maybank2u</option><option>CIMB Clicks</option><option>Public Bank</option><option>RHB Now</option></select></label>
                </div>
                <div id="card-payment" class="payment-simulator">
                    <label>Demo card number<input type="text" value="4111 1111 1111 1111" readonly></label>
                    <p>No external payment request is sent and no real charge is made.</p>
                </div>
            </fieldset>

            <label class="simulation-switch compact" for="demo-challenge">
                <input id="demo-challenge" type="checkbox" name="demo_challenge" value="1" @checked(session('force_demo_challenge'))>
                <span><strong>Force adaptive movement challenge</strong><small>Enable this to demonstrate elevated-risk verification.</small></span>
            </label>
            @if(session('security_challenge_passed_id'))
                <p class="verification-ready">✓ Verification passed. This checkout can continue.</p>
            @endif

            <div class="checkout-total"><span>Order total</span><strong>RM {{ number_format($total, 2) }}</strong></div>
            <button class="button accent checkout-submit" type="submit">Proceed to payment & issue e-ticket</button>
            <p class="payment-disclaimer">FYP simulation only. The selected method is recorded with the order, but no real financial transaction occurs.</p>
        </form>
        @endif
    </section>
</div>
@endif
@endsection
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script src="{{ asset('js/telemetry.js') }}?v={{ filemtime(public_path('js/telemetry.js')) }}"></script>
<script>
    const paymentQr = document.getElementById('payment-qrcode');
    if (window.QRCode && paymentQr) new QRCode(paymentQr, { text: paymentQr.dataset.value, width: 176, height: 176, colorDark: '#07101f', colorLight: '#ffffff' });

    function updatePaymentView() {
        const selected = document.querySelector('input[name="payment_method"]:checked')?.value;
        document.getElementById('wallet-payment')?.classList.toggle('active', selected === 'tng' || selected === 'boost');
        document.getElementById('fpx-payment')?.classList.toggle('active', selected === 'fpx');
        document.getElementById('card-payment')?.classList.toggle('active', selected === 'card');
        const instruction = document.getElementById('wallet-instruction');
        if (instruction) instruction.textContent = selected === 'boost' ? 'Scan the simulated DuitNow QR with Boost eWallet' : 'Scan the simulated DuitNow QR with TNG eWallet';
    }
    document.querySelectorAll('input[name="payment_method"]').forEach(function (input) { input.addEventListener('change', updatePaymentView); });
    updatePaymentView();
</script>
@endpush
