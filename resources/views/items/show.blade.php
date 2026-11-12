@extends('layouts.app')
@section('title', $item->ticketCategory->event->title)
@section('body-class', 'ticketing-theme allocation-page')
@section('content')
@php
    $event = $item->ticketCategory->event;
    $maxSelectable = min($item->stock, $item->remaining_purchase_allowance);
@endphp

<nav class="breadcrumb dark-breadcrumb" aria-label="Breadcrumb">
    <a href="{{ route('items.index') }}">World tours</a><span aria-hidden="true">/</span><span>{{ $event->title }}</span>
</nav>

<div class="allocation-layout">
    <section class="event-intelligence-panel">
        <div class="tour-switcher">
            <span class="event-sale-badge on_sale">Active tour · On sale</span>
            <select id="allocation-switcher" aria-label="Choose ticket category">
                @foreach($eventItems as $eventItem)
                    <option value="{{ route('items.show', $eventItem) }}" @selected($eventItem->is($item))>
                        {{ $eventItem->ticketCategory->name }} · RM {{ number_format($eventItem->price, 2) }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="allocation-event-image">
            <img src="{{ $event->image_url }}" alt="Concert atmosphere for {{ $event->title }}">
        </div>

        <h1>{{ $event->title }}</h1>
        <p class="allocation-meta"><strong>Venue:</strong> {{ $event->venue->name }}, {{ $event->venue->location }}<br><strong>Date & time:</strong> {{ $event->starts_at->format('d M Y, H:i') }}</p>

        <div class="telemetry-block">
            <h2>Live behavioural telemetry stream</h2>
            <code>Points: <span id="telemetry-points">0</span> | Mean jitter: <span id="telemetry-jitter">0.000</span> | Headless: <span id="telemetry-headless">false</span></code>
        </div>

        <label class="simulation-switch" for="force-challenge">
            <input id="force-challenge" form="ticket-selection-form" type="checkbox" name="demo_challenge" value="1">
            <span><strong>Simulation mode: Force adaptive verification</strong><small>Use this during your FYP demonstration to trigger the Phaser movement challenge at checkout.</small></span>
        </label>

        <div class="about-guard">
            <strong>◆ About TicketingGuard</strong>
            <p>This combined FYP applies account limits, behavioural telemetry, adaptive verification, row-level inventory locking and signed QR e-tickets in one Laravel transaction flow.</p>
        </div>
    </section>

    <section class="purchase-allocation-panel">
        <p class="eyebrow">PROTECTED TICKET ALLOCATION</p>
        <h2>Purchase & Ticket Allocation</h2>
        <div class="customer-fields">
            <label>Full name<input type="text" value="{{ auth()->user()->name }}" readonly></label>
            <label>Email address<input type="email" value="{{ auth()->user()->email }}" readonly></label>
        </div>

        <label class="allocation-select-label">Select ticket category / seating tier
            <select id="allocation-selector">
                @foreach($eventItems as $eventItem)
                    <option value="{{ route('items.show', $eventItem) }}" @selected($eventItem->is($item))>
                        {{ $eventItem->ticketCategory->name }} — RM {{ number_format($eventItem->price, 2) }} ({{ $eventItem->stock }} remaining)
                    </option>
                @endforeach
            </select>
        </label>

        <div class="selected-allocation-summary">
            <div><span>Selected allocation</span><strong>{{ $item->ticketCategory->name }}</strong></div>
            <div><span>Price per ticket</span><strong>RM {{ number_format($item->price, 2) }}</strong></div>
            <div><span>Available quota</span><strong>{{ number_format($item->stock) }}</strong></div>
            <div><span>Account allowance</span><strong>{{ $item->remaining_purchase_allowance }} / {{ $item->purchase_limit }}</strong></div>
        </div>

        <div class="limit-callout dark-limit-callout">
            <strong>Organizer limit: {{ $item->purchase_limit }} per customer account</strong>
            <span>You previously purchased {{ $item->already_purchased }}. The server checks the cumulative limit again during checkout.</span>
        </div>

        <form id="ticket-selection-form" action="{{ route('cart.store', $item) }}" method="POST" class="allocation-purchase-form">
            @csrf
            <label>Quantity
                <input type="number" name="quantity" min="1" max="{{ max(1, $maxSelectable) }}" value="1" @disabled($maxSelectable === 0)>
            </label>
            <button class="button accent" type="submit" @disabled($maxSelectable === 0)>
                {{ $maxSelectable > 0 ? 'Add selection & continue to cart' : 'Account limit reached' }}
            </button>
        </form>

        <div class="checkout-preview">
            <span>Next step</span>
            <p>Your selection opens the cart automatically, where you choose a simulated payment method and run protected checkout.</p>
            <div><b>TNG eWallet</b><b>Boost</b><b>FPX</b><b>Card</b></div>
        </div>
    </section>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/telemetry.js') }}?v={{ filemtime(public_path('js/telemetry.js')) }}"></script>
<script>
    ['allocation-switcher', 'allocation-selector'].forEach(function (id) {
        const selector = document.getElementById(id);
        if (selector) selector.addEventListener('change', function () { window.location.assign(this.value); });
    });
</script>
@endpush
