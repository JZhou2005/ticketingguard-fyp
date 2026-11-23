@extends('layouts.app')
@section('title', 'Ticket verification')
@section('body-class', 'ticketing-theme tickets-page')
@section('content')
<section class="verification-result {{ $isValid ? 'valid' : 'invalid' }}">
    <div class="verification-icon">{{ $isValid ? '✓' : '!' }}</div>
    <p class="eyebrow">PUBLIC TICKET CHECK</p>
    <h1>{{ $isValid ? 'Valid e-ticket' : 'Ticket not valid' }}</h1>
    <p>{{ $isValid ? 'The verification hash matches an active ticket issued by TicketingGuard.' : 'The supplied verification value is incorrect, or this ticket is no longer active.' }}</p>
    <dl class="ticket-facts">
        <div><dt>Ticket ID</dt><dd>{{ $ticket->id }}</dd></div>
        <div><dt>Item</dt><dd>{{ $ticket->orderItem->item_name }}</dd></div>
        <div><dt>Order reference</dt><dd>{{ $ticket->orderItem->order->reference }}</dd></div>
        <div><dt>Go to</dt><dd>{{ $ticket->locationSummary() }}</dd></div>
        <div><dt>System status</dt><dd>{{ $ticket->status }}</dd></div>
    </dl>
</section>
@endsection
