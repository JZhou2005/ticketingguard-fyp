@extends('layouts.app')
@section('title', 'Explore Concerts & World Tours')
@section('body-class', 'ticketing-theme catalog-page')
@section('content')
<section class="concert-hero catalog-hero">
    <div class="concert-hero-content">
        <span class="hero-kicker">PROTECTED CONCERT ALLOCATION PORTAL</span>
        <h1>Concert tickets, fairly allocated.</h1>
        <p>Find your next live show. Explore dates and seating tiers, then check out through our protected ticket gateway.</p>
    </div>
</section>

<section class="performer-section" aria-labelledby="performer-heading">
    <div class="performer-heading"><div><p class="eyebrow">DISCOVER LIVE MUSIC</p><h2 id="performer-heading">Featured performers</h2></div><span>{{ $events->count() }} upcoming tours</span></div>
    @php
        $featuredTitles = [
            'BigBang: World Tour 2027',
            'BTS World Tour: Kuala Lumpur',
            'Jay Chou World Tour: Kuala Lumpur',
            'Alan Tam Live in Kuala Lumpur',
            'Westlife Live in Kuala Lumpur',
        ];
        $featuredEvents = collect($featuredTitles)
            ->map(fn ($title) => $events->firstWhere('title', $title))
            ->filter();
    @endphp
    <div class="performer-strip">
        @foreach($featuredEvents as $featured)
            @php
                $featuredItem = $featured->ticketCategories->pluck('item')
                    ->filter(fn ($candidate) => $candidate?->is_active && $candidate->stock > 0)
                    ->sortBy('price')->first();
            @endphp
            <a class="performer-card" href="{{ $featuredItem ? route('items.show', $featuredItem) : route('items.index', ['sale' => 'presale']) }}">
                <img src="{{ $featured->image_url }}" alt="" loading="lazy">
                <span><strong>{{ $featured->title }}</strong><small>{{ $featured->dateRangeLabel() }} · {{ $featured->venue->name }}</small></span>
            </a>
        @endforeach
    </div>
</section>

<div class="catalog-toolbar">
    <div><p class="eyebrow">WORLD TOURS & PRESALE ALLOCATIONS</p><h2>Choose your event</h2></div>
    <nav class="filter-chips" aria-label="Event sale filters">
        <a class="{{ $filter === 'all' ? 'active' : '' }}" href="{{ route('items.index') }}">All tours</a>
        <a class="on-sale {{ $filter === 'on_sale' ? 'active' : '' }}" href="{{ route('items.index', ['sale' => 'on_sale']) }}">● 2026: On sale</a>
        <a class="presale {{ $filter === 'presale' ? 'active' : '' }}" href="{{ route('items.index', ['sale' => 'presale']) }}">★ 2027: Presale</a>
    </nav>
</div>

<section class="event-card-grid" aria-label="Available concerts">
@forelse($events as $event)
    @php
        $eventItems = $event->ticketCategories->pluck('item')->filter();
        $availableItems = $eventItems->filter(fn ($candidate) => $candidate->is_active && $candidate->stock > 0 && $candidate->remaining_purchase_allowance > 0);
        $entryItem = $availableItems->sortBy('price')->first();
        $lowestPrice = $eventItems->min('price');
        $saleLabel = $event->status === 'draft' ? '2027 Presale' : ($event->status === 'sold_out' ? 'Sold out' : 'On sale');
    @endphp
    <article class="event-card">
        <div class="event-image-wrap">
            <img src="{{ $event->image_url }}" alt="Concert atmosphere for {{ $event->title }}">
            <span class="event-sale-badge {{ $event->status }}">{{ $saleLabel }}</span>
        </div>
        <div class="event-card-body">
            <p class="event-date">{{ $event->scheduleLabel() }}</p>
            <h3>{{ $event->title }}</h3>
            <p>{{ $event->venue->name }} · {{ $event->venue->location }}</p>
            <div class="event-card-stats">
                <span><b>{{ $eventItems->count() }}</b> seating tiers</span>
                <span>From <b>RM {{ number_format($lowestPrice, 2) }}</b></span>
            </div>
            @if($entryItem)
                <span class="event-card-limit" data-max="{{ $entryItem->remaining_purchase_allowance }}">Limit {{ $entryItem->purchase_limit }} per account · {{ $entryItem->remaining_purchase_allowance }} allowance remaining</span>
                <a class="button event-card-button" href="{{ route('items.show', $entryItem) }}">View ticket allocations <span aria-hidden="true">→</span></a>
            @else
                <span class="button event-card-button disabled">{{ $event->status === 'draft' ? 'Presale opens later' : 'Allocation unavailable' }}</span>
            @endif
        </div>
    </article>
@empty
    <div class="empty-state"><h2>No tours match this filter</h2><p>Choose another sale period to view its allocations.</p></div>
@endforelse
</section>
@if($recentOrders->isNotEmpty())
<section class="section-card recent-orders-card"><div class="section-title"><h2>Your recent transactions</h2><a href="{{ route('tickets.index') }}">View issued tickets</a></div><div class="table-wrap"><table><thead><tr><th>Reference</th><th>Time</th><th>Total</th><th>Status</th></tr></thead><tbody>@foreach($recentOrders as $order)<tr><td><code>{{ Str::limit($order->reference, 18) }}</code></td><td>{{ $order->created_at->format('d M Y, H:i') }}</td><td>RM {{ number_format($order->total, 2) }}</td><td><span class="status {{ $order->status }}">{{ str_replace('_', ' ', $order->status) }}</span></td></tr>@endforeach</tbody></table></div></section>
@endif
@endsection
