@extends('layouts.app')
@section('title', 'My tickets')
@section('body-class', 'ticketing-theme tickets-page')
@section('content')
<div class="page-heading"><div><p class="eyebrow">ISSUED E-TICKETS</p><h1>My tickets</h1><p class="muted">Each purchased unit has a unique verification reference and QR destination.</p></div><a class="button secondary" href="{{ route('items.index') }}">Browse events</a></div>
<section class="ticket-grid">
@forelse($tickets as $ticket)
    <a class="ticket-card" href="{{ route('tickets.show', $ticket) }}">
        <span class="ticket-stub">{{ strtoupper(substr($ticket->id, 0, 8)) }}</span>
        <div><small>{{ $ticket->orderItem->order->reference }}</small><h2>{{ $ticket->orderItem->item_name }}</h2><p>{{ $ticket->locationSummary() }}</p><p>Issued {{ $ticket->issued_at->format('d M Y, H:i') }}</p></div>
        <span class="status {{ $ticket->status === 'valid' ? 'completed' : 'rolled_back' }}">{{ $ticket->status }}</span>
    </a>
@empty
    <div class="empty-state section-card"><h2>No tickets issued yet</h2><p>Complete a protected checkout to generate your first e-ticket.</p><a class="button" href="{{ route('items.index') }}">Browse events</a></div>
@endforelse
</section>
@endsection
