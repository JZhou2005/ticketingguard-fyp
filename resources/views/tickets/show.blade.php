@extends('layouts.app')
@section('title', 'E-ticket')
@section('body-class', 'ticketing-theme tickets-page')
@section('content')
@php($verificationUrl = route('tickets.verify', [$ticket, $ticket->verification_hash]))
<nav class="breadcrumb"><a href="{{ route('tickets.index') }}">My tickets</a><span>/</span><span>{{ $ticket->orderItem->item_name }}</span></nav>
<div class="ticket-toolbar"><a class="button accent" href="{{ route('checkout.tickets.pdf', $ticket->orderItem->order) }}">Download all tickets from this order</a></div>
<section class="electronic-ticket">
    <div>
        <p class="eyebrow">OFFICIAL TICKETINGGUARD E-TICKET</p>
        <h1>{{ $ticket->orderItem->item_name }}</h1>
        <dl class="ticket-facts">
            <div><dt>Ticket ID</dt><dd>{{ $ticket->id }}</dd></div>
            <div><dt>Order</dt><dd>{{ $ticket->orderItem->order->reference }}</dd></div>
            <div><dt>Issued to</dt><dd>{{ $ticket->user->name }}</dd></div>
            <div><dt>Go to</dt><dd>{{ $ticket->locationSummary() }}</dd></div>
            <div><dt>Status</dt><dd><span class="status completed">{{ $ticket->status }}</span></dd></div>
        </dl>
    </div>
    <div class="qr-panel">
        <div id="ticket-qrcode" data-value="{{ $verificationUrl }}"></div>
        <small>Scan to verify this ticket</small>
        <a href="{{ $verificationUrl }}">Open verification page</a>
    </div>
</section>
@endsection
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>const qr=document.getElementById('ticket-qrcode');if(window.QRCode&&qr){new QRCode(qr,{text:qr.dataset.value,width:180,height:180,colorDark:'#10231d',colorLight:'#ffffff'});}</script>
@endpush
