@extends('layouts.app')
@section('title', 'Order receipt')
@section('body-class', 'ticketing-theme receipt-page')
@section('content')
@php
    $ticketCount = $order->items->sum(fn ($orderItem) => $orderItem->tickets->count());
    $riskLabel = match ($order->risk_level) {
        'critical' => 'Critical review',
        'high' => 'Challenged',
        'medium' => 'Elevated review',
        default => 'Organic pass',
    };
@endphp

<div class="receipt-toolbar"><a class="button secondary" href="{{ route('checkout.success', $order) }}">← Back to confirmation</a><a class="button accent" href="{{ route('checkout.tickets.pdf', $order) }}">Download {{ $ticketCount }} e-ticket{{ $ticketCount === 1 ? '' : 's' }} PDF</a><button class="button" type="button" onclick="window.print()">Print / Save receipt</button></div>
<article class="audit-receipt">
    <header class="receipt-header">
        <div><p class="eyebrow">TICKETINGGUARD SECURE BOX OFFICE</p><h1>E-Ticket Order Receipt</h1><p>TicketingGuard Enterprise Solutions Sdn. Bhd.</p><small>FYP demonstration receipt · not a tax invoice</small></div>
        <div class="receipt-status"><strong>CONFIRMED &amp; ISSUED</strong><span>{{ $order->created_at?->format('d M Y, H:i') }}</span></div>
    </header>

    <div class="receipt-facts">
        <div><span>Order reference</span><strong>{{ $order->reference }}</strong></div>
        <div><span>Customer</span><strong>{{ $order->user->name }}</strong><small>{{ $order->user->email }}</small></div>
        <div><span>Tickets issued</span><strong>{{ $ticketCount }}</strong></div>
        <div><span>Payment method</span><strong>{{ str_replace('_', ' ', ucfirst($order->payment_method ?? 'demo')) }}</strong></div>
    </div>

    <section class="receipt-section">
        <h2>Order statement</h2>
        <div class="receipt-table">
            @foreach($order->items as $orderItem)
                <div class="receipt-line receipt-line-heading"><div><strong>{{ $orderItem->item_name }}</strong><small>{{ $orderItem->quantity }} × RM {{ number_format($orderItem->unit_price, 2) }}</small></div><b>RM {{ number_format($orderItem->quantity * (float) $orderItem->unit_price, 2) }}</b></div>
                @if($orderItem->selected_locations)
                    <div class="receipt-line receipt-subline"><span>Ticket locations: {{ collect($orderItem->selected_locations)->map(fn (array $location): string => ($location['type'] ?? 'reserved') === 'reserved' ? 'Section '.($location['section'] ?? '—').' · Row '.($location['row'] ?? '—').' · Seat '.($location['seat'] ?? '—') : ucfirst(str_replace('_', ' ', $location['type'] ?? 'entry')).': '.($location['zone'] ?? 'zone not configured'))->implode(' | ') }}</span><b>RM {{ number_format($orderItem->seat_fee_total, 2) }}</b></div>
                @elseif($orderItem->selected_seats)
                    <div class="receipt-line receipt-subline"><span>Reserved seats: {{ implode(', ', $orderItem->selected_seats) }}</span><b>RM {{ number_format($orderItem->seat_fee_total, 2) }}</b></div>
                @endif
            @endforeach
            <div class="receipt-total"><span>Total demonstration amount</span><strong>RM {{ number_format($order->total, 2) }}</strong></div>
        </div>
    </section>

    <section class="receipt-section">
        <h2>Issued e-tickets</h2>
        <div class="receipt-ticket-list">
            @foreach($order->items as $orderItem)
                @foreach($orderItem->tickets as $ticket)
                    @php($verificationUrl = route('tickets.verify', [$ticket, $ticket->verification_hash]))
                    <div class="receipt-ticket"><div><strong>{{ $orderItem->item_name }}</strong><span>Ticket {{ $ticket->id }}</span><span>{{ $ticket->locationSummary() }}</span></div><div class="receipt-qr" data-qr-value="{{ $verificationUrl }}"></div></div>
                @endforeach
            @endforeach
        </div>
    </section>

    <section class="receipt-risk"><div><strong>Adaptive security assessment</strong><span>Server-recorded checkout risk, capped at 10.</span></div><b>{{ $order->risk_score }}/10 · {{ $riskLabel }}</b></section>
    <p class="receipt-note">This receipt records a protected FYP transaction. Payment methods are simulated unless a verified hosted payment callback is configured. QR codes open the server-side ticket verification page.</p>
</article>
@endsection
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>document.querySelectorAll('[data-qr-value]').forEach(function (node) { if (window.QRCode) new QRCode(node, {text: node.dataset.qrValue, width: 96, height: 96, colorDark: '#13231d', colorLight: '#ffffff'}); });</script>
@endpush
