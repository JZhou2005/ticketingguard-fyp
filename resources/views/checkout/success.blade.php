@extends('layouts.app')
@section('title', 'Purchase successful')
@section('body-class', 'ticketing-theme success-page')
@section('content')
@php
    $ticketCount = $order->items->sum(fn ($item) => $item->tickets->count());
    $paymentLabels = ['tng' => 'TNG eWallet', 'boost' => 'Boost eWallet', 'fpx' => 'FPX Online Banking', 'public_bank_fpx' => 'Public Bank via FPX', 'card' => 'Credit / Debit Card', 'demo_gateway' => 'Demo Gateway'];
@endphp

<section class="purchase-success-page">
    <div class="success-check" aria-hidden="true">✓</div>
    <p class="eyebrow">PURCHASE CONFIRMED</p>
    <h1>Your tickets are ready!</h1>
    <p class="lead">Your payment simulation and protected inventory transaction were completed successfully. The selected items have been removed from your cart.</p>

    <div class="confirmation-summary">
        <div><span>Order reference</span><strong>{{ $order->reference }}</strong></div>
        <div><span>Total paid</span><strong>RM {{ number_format($order->total, 2) }}</strong></div>
        <div><span>Tickets issued</span><strong>{{ $ticketCount }}</strong></div>
        <div><span>Payment simulation</span><strong>{{ $paymentLabels[$order->payment_method] ?? 'Demo Gateway' }}</strong></div>
        <div><span>Status</span><strong class="status completed">Completed</strong></div>
    </div>

    <div class="purchased-items">
        <h2>Purchase details</h2>
        @foreach($order->items as $item)
            <article>
                <div><strong>{{ $item->item_name }}</strong><span>{{ $item->quantity }} × RM {{ number_format($item->unit_price, 2) }}</span></div>
                <b>RM {{ number_format($item->subtotal, 2) }}</b>
            </article>
        @endforeach
    </div>

    <div class="actions success-actions">
        <a class="button" href="{{ route('tickets.index') }}">View my e-tickets</a>
        <a class="button accent" href="{{ route('checkout.tickets.pdf', $order) }}">Download {{ $ticketCount }} e-ticket{{ $ticketCount === 1 ? '' : 's' }} PDF</a>
        <a class="button secondary" href="{{ route('checkout.receipt', $order) }}">View order receipt</a>
        <a class="button secondary" href="{{ route('items.index') }}">Continue browsing</a>
    </div>
</section>

<dialog id="purchase-success-dialog" class="purchase-success-dialog" aria-labelledby="purchase-success-title">
    <form method="dialog">
        <button class="dialog-close" aria-label="Close confirmation">×</button>
        <div class="success-check" aria-hidden="true">✓</div>
        <p class="eyebrow">TRANSACTION COMPLETED</p>
        <h2 id="purchase-success-title">Ticket purchase successful!</h2>
        <p>Your order has been completed and <strong>{{ $ticketCount }} {{ Str::plural('e-ticket', $ticketCount) }}</strong> {{ $ticketCount === 1 ? 'has' : 'have' }} been issued.</p>
        <div class="dialog-reference"><span>Order reference</span><code>{{ $order->reference }}</code></div>
        <div class="dialog-actions">
            <a class="button" href="{{ route('tickets.index') }}">View my tickets</a>
            <button class="button secondary" value="close">Stay on confirmation</button>
        </div>
    </form>
</dialog>
@endsection
@push('scripts')
<script>
    const purchaseDialog = document.getElementById('purchase-success-dialog');
    if (purchaseDialog && typeof purchaseDialog.showModal === 'function') {
        purchaseDialog.showModal();
    } else if (purchaseDialog) {
        purchaseDialog.setAttribute('open', 'open');
    }
</script>
@endpush
