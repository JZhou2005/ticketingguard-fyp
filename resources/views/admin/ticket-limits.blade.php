@extends('layouts.app')
@section('title', 'Ticket purchase limits')
@section('head')
<link rel="stylesheet" href="{{ asset('css/admin-ui.css') }}?v={{ filemtime(public_path('css/admin-ui.css')) }}">
@endsection
@section('content')
@php
    $eventGroups = $categories->groupBy('event_id')->sortBy(function ($rows) {
        $startsAt = $rows->first()->event->starts_at;
        return ($startsAt->isPast() ? '1' : '0').$startsAt->format('YmdHis');
    });
@endphp
<div class="tg-admin-page tg-admin-limits">
    <x-admin.page-header eyebrow="Organizer sales control" title="Ticket purchase limits" description="Set the maximum cumulative quantity each account may purchase in a ticket category. Completed purchases count toward the cap.">
        <x-slot:actions><span class="tg-admin-timestamp">{{ $eventGroups->count() }} event(s) · {{ $categories->count() }} category limits</span></x-slot:actions>
    </x-admin.page-header>
    <div class="tg-admin-limit-toolbar" role="search" aria-label="Find events and categories">
        <label>Search events or categories<input type="search" id="tg-limit-search" placeholder="Event or category name"></label>
        <label>Event<select id="tg-limit-event"><option value="all">All events</option>@foreach($eventGroups as $eventId => $rows)<option value="{{ $eventId }}">{{ $rows->first()->event->title }}</option>@endforeach</select></label>
        <label>Status<select id="tg-limit-status"><option value="all">All statuses</option><option value="upcoming">Upcoming</option><option value="ended">Ended</option></select></label>
    </div>
    @if($categories->isNotEmpty())
        <p class="tg-admin-page-description">Categories are grouped by event. Stock sold/remaining is not provided to this admin page. Changes below are staged until you save them.</p>
        <div class="tg-admin-event-list" id="tg-limit-events">
            @foreach($eventGroups as $eventId => $rows)
                @php
                    $event = $rows->first()->event;
                    $isEnded = $event->starts_at->isPast();
                @endphp
                <details class="tg-admin-event-card {{ $isEnded ? 'is-ended' : '' }}" data-tg-event data-tg-event-id="{{ $eventId }}" data-tg-event-title="{{ Str::lower($event->title) }}" data-tg-status="{{ $isEnded ? 'ended' : 'upcoming' }}" @if(!$isEnded && $loop->first) open @endif>
                    <summary>
                        <div><h2>{{ $event->title }}</h2><p>{{ $event->starts_at->format('d M Y, H:i') }} · {{ $event->venue?->name ?? 'Venue not set' }} · {{ $rows->count() }} category/categories</p></div>
                        <span class="tg-admin-event-status {{ $isEnded ? 'tg-admin-event-status--ended' : '' }}">{{ $isEnded ? 'Ended' : 'Upcoming' }}</span>
                    </summary>
                    <div class="tg-admin-event-body">
                        @foreach($rows as $category)
                            <div class="tg-admin-limit-row" data-tg-limit-row data-tg-category="{{ Str::lower($category->name) }}" data-tg-original="{{ $category->purchase_limit }}">
                                <div><strong>{{ $category->name }}</strong><small>Maximum tickets per customer account</small></div>
                                <form action="{{ route('admin.ticket-limits.update', $category) }}" method="POST" data-tg-limit-form>
                                    @csrf @method('PUT')
                                    <div class="tg-admin-limit-stepper">
                                        <button type="button" data-tg-step="-1" aria-label="Decrease purchase limit for {{ $category->name }}">−</button>
                                        <input type="number" name="purchase_limit" min="1" max="20" step="1" value="{{ $category->purchase_limit }}" aria-label="Purchase limit for {{ $category->name }}" required>
                                        <button type="button" data-tg-step="1" aria-label="Increase purchase limit for {{ $category->name }}">+</button>
                                        <span>tickets</span>
                                    </div>
                                    <button class="button small" type="submit" data-tg-native-save>Save this category</button>
                                </form>
                                <span class="tg-admin-field-error" data-tg-limit-error role="alert" hidden></span>
                            </div>
                        @endforeach
                        <div class="tg-admin-event-apply">
                            <label for="tg-event-value-{{ $eventId }}">Apply one cap to all categories in this event</label>
                            <input id="tg-event-value-{{ $eventId }}" type="number" min="1" max="20" step="1" value="8" data-tg-apply-value>
                            <button type="button" class="button small" data-tg-apply-all>Stage for all</button>
                        </div>
                    </div>
                </details>
            @endforeach
        </div>
        <div id="tg-limit-filter-empty" class="tg-admin-hidden"><x-admin.empty-state title="No matching events" description="Try a different search term or status filter." /></div>
        <x-admin.sticky-save-bar id="tg-limit-save-bar" label="change(s) across all events" />
        <p class="tg-admin-sample-note">Saving uses the existing category-by-category endpoint. If one save fails, earlier successful changes remain saved and the remaining changes stay highlighted.</p>
    @else
        <x-admin.empty-state title="No ticket categories configured" description="When events and ticket categories are added, their purchase limits will appear here." />
    @endif
</div>
<x-admin.toast />
<x-admin.confirm-modal />
@endsection
@push('scripts')
<script type="module" src="{{ asset('js/admin-ticket-limits.js') }}?v={{ filemtime(public_path('js/admin-ticket-limits.js')) }}"></script>
@endpush
