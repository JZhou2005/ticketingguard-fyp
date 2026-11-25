@extends('layouts.app')
@section('title', $item->ticketCategory->event->title)
@section('body-class', 'ticketing-theme allocation-page')
@section('content')
@php
    $event = $item->ticketCategory->event;
    $maxSelectable = min($item->stock, $item->remaining_purchase_allowance);
    $dialogOptionMax = min(\App\Services\TicketPurchaseLimitService::EVENT_LIMIT, (int) $item->purchase_limit);
    $isUnifi = str_contains(strtolower($event->venue->name), 'unifi arena');
    $isBukitJalil = str_contains(strtolower($event->venue->name.' '.$event->venue->location), 'bukit jalil');
    $usedNationalTierItems = [];
    $pickNationalTierItem = function (array $needles) use ($eventItems, &$usedNationalTierItems) {
        $found = $eventItems->first(function ($eventItem) use ($needles, $usedNationalTierItems): bool {
            if (in_array($eventItem->id, $usedNationalTierItems, true)) {
                return false;
            }
            $name = strtolower($eventItem->ticketCategory->name);
            foreach ($needles as $needle) {
                if (str_contains($name, $needle)) {
                    return true;
                }
            }
            return false;
        });
        if ($found) {
            $usedNationalTierItems[] = $found->id;
        }
        return $found;
    };
    $fallbackNationalTierItem = function () use ($eventItems, &$usedNationalTierItems) {
        $found = $eventItems->first(fn ($eventItem): bool => ! in_array($eventItem->id, $usedNationalTierItems, true));
        if ($found) {
            $usedNationalTierItems[] = $found->id;
        }
        return $found;
    };
    $nationalTierItems = collect([
        'floor' => $pickNationalTierItem(['soundcheck', 'vip', 'floor', 'pit']) ?: $fallbackNationalTierItem(),
        'lower' => $pickNationalTierItem(['cat 1', 'lower']) ?: $fallbackNationalTierItem(),
        'middle' => $pickNationalTierItem(['cat 3', 'middle']) ?: $fallbackNationalTierItem(),
        'upper' => $pickNationalTierItem(['cat 5', 'upper', 'tier']) ?: $fallbackNationalTierItem(),
    ])->filter();
    $nationalSectionCounts = ['floor' => 4, 'lower' => 8, 'middle' => 12, 'upper' => 16];
    $illustrativeSections = collect();
    foreach ($nationalSectionCounts as $tier => $count) {
        $tierItem = $nationalTierItems->get($tier);
        if (! $tierItem) {
            continue;
        }
        $prefix = ['floor' => 'F', 'lower' => 'L', 'middle' => 'M', 'upper' => 'U'][$tier];
        foreach (range(1, $count) as $sectionNumber) {
            $illustrativeSections->push([
                'label' => $prefix.str_pad((string) $sectionNumber, 2, '0', STR_PAD_LEFT),
                'tier' => $tier,
                'item' => $tierItem,
                'category_id' => $tierItem->ticket_category_id,
                'category' => $tierItem->ticketCategory->name,
                'price' => (float) $tierItem->price,
                'stock' => (int) $tierItem->stock,
                'type' => $tier === 'floor' ? 'Floor / VIP' : 'Reserved seating',
            ]);
        }
    }
    $hasVerifiedNationalMap = $eventItems->contains(function ($eventItem) use ($categoryMaps): bool {
        $map = $categoryMaps[$eventItem->ticket_category_id] ?? [];
        return ($map['verified'] ?? false) && ! empty($map['sections']);
    });
    $nationalSectionCards = collect();
    if ($hasVerifiedNationalMap) {
        foreach ($eventItems as $eventItem) {
            $map = $categoryMaps[$eventItem->ticket_category_id] ?? [];
            if (! ($map['verified'] ?? false)
                || ($map['allocation_type'] ?? 'reserved') !== 'reserved'
                || empty($map['sections'])) {
                continue;
            }

            $tier = $nationalTierItems->search(fn ($tierItem): bool => $tierItem?->is($eventItem));
            foreach ($map['sections'] as $section) {
                $nationalSectionCards->push([
                    'label' => $section['label'],
                    'tier' => $tier === false ? 'verified' : $tier,
                    'item' => $eventItem,
                    'category_id' => $eventItem->ticket_category_id,
                    'category' => $eventItem->ticketCategory->name,
                    'price' => (float) $eventItem->price,
                    'stock' => (int) ($section['available'] ?? 0),
                    'type' => 'Reserved seating',
                    'has_section_inventory' => true,
                ]);
            }
        }
    }
    $hasVerifiedUnifiMap = $eventItems->contains(function ($eventItem) use ($categoryMaps): bool {
        $map = $categoryMaps[$eventItem->ticket_category_id] ?? [];
        return ($map['verified'] ?? false)
            && ($map['allocation_type'] ?? 'reserved') === 'reserved'
            && ! empty($map['sections']);
    });
    $unifiSectionCards = collect();
    if ($hasVerifiedUnifiMap) {
        foreach ($eventItems as $eventItem) {
            $map = $categoryMaps[$eventItem->ticket_category_id] ?? [];
            if (! ($map['verified'] ?? false) || ($map['allocation_type'] ?? 'reserved') !== 'reserved') {
                continue;
            }
            foreach ($map['sections'] as $section) {
                $sectionType = ($section['type'] ?? 'seated') === 'standing'
                    ? 'Standing area · No reserved seat'
                    : 'Reserved seating';
                $unifiSectionCards->push([
                    'label' => $section['label'],
                    'tier' => 'verified',
                    'item' => $eventItem,
                    'category_id' => $eventItem->ticket_category_id,
                    'category' => $eventItem->ticketCategory->name,
                    'price' => (float) $eventItem->price,
                    'stock' => (int) ($section['available'] ?? 0),
                    'type' => $sectionType,
                    'has_section_inventory' => true,
                ]);
            }
        }
    }
    $currentUnifiMap = $categoryMaps[$item->ticket_category_id] ?? [];
    $currentUnifiSections = collect($currentUnifiMap['sections'] ?? [])
        ->pluck('label')
        ->filter()
        ->values();
    $currentUnifiZone = filled($item->ticketCategory->allocation_zone)
        ? $item->ticketCategory->allocation_zone
        : null;
    $currentUnifiAllocation = strtolower($item->ticketCategory->name);
    $currentUnifiIsStanding = str_contains($currentUnifiAllocation, 'standing') || str_contains($currentUnifiAllocation, 'pit');
    $currentUnifiIsGeneral = str_contains($currentUnifiAllocation, 'general admission');
    $currentUnifiLocation = $currentUnifiIsStanding || $currentUnifiIsGeneral
        ? ($currentUnifiZone ?: ($currentUnifiIsStanding ? 'Standing area' : 'General admission')).' · No reserved seat'
        : ($currentUnifiSections->isNotEmpty()
            ? 'Choose a section · '.$currentUnifiSections->implode(', ')
            : 'Reserved seating · section selected during allocation');
@endphp

<header class="event-purchase-header">
    <div class="event-purchase-identity">
        <img src="{{ $event->image_url }}" alt="">
        <div>
            <p class="eyebrow">PROTECTED TICKET ALLOCATION</p>
            <h1>{{ $event->title }}</h1>
            <p>{{ $event->scheduleLabel() }} · {{ $event->venue->name }}, {{ $event->venue->location }}</p>
        </div>
    </div>
    <div class="event-purchase-actions">
        <span class="event-sale-badge on_sale">Active tour · On sale</span>
        <select id="allocation-switcher" class="allocation-switcher-hidden" aria-label="Choose ticket category">
            @foreach($eventItems as $eventItem)
                <option value="{{ route('items.show', $eventItem) }}" @selected($eventItem->is($item))>{{ $eventItem->ticketCategory->name }} · RM {{ number_format($eventItem->price, 2) }} · {{ number_format($eventItem->stock) }} left</option>
            @endforeach
        </select>
    </div>
</header>

<dialog id="quantity-dialog" class="quantity-dialog" data-quantity-dialog data-event-id="{{ $event->id }}" data-user-id="{{ auth()->id() }}" aria-labelledby="quantity-dialog-title">
    <div class="quantity-dialog-card">
        <button type="button" class="dialog-close" data-quantity-dialog-close aria-label="Close ticket quantity dialog">×</button>
        <p class="eyebrow">TICKET GROUP</p>
        <h2 id="quantity-dialog-title">How many tickets?</h2>
        <p class="quantity-dialog-note">Choose the number of tickets you want for this concert. The concert limit is {{ \App\Services\TicketPurchaseLimitService::EVENT_LIMIT }} tickets across all categories; this category allows up to {{ $item->purchase_limit }}. You can change it later from the quantity control.</p>
        <div class="quantity-options" role="radiogroup" aria-label="Ticket quantity choices">
            @for($quantityOption = 1; $quantityOption <= max(1, $dialogOptionMax); $quantityOption++)
                <button type="button" class="quantity-option" data-quantity-option data-quantity-value="{{ $quantityOption }}" role="radio" aria-checked="{{ $quantityOption === 1 ? 'true' : 'false' }}" @disabled($quantityOption > $maxSelectable) aria-disabled="{{ $quantityOption > $maxSelectable ? 'true' : 'false' }}">
                    {{ $quantityOption }} ticket{{ $quantityOption === 1 ? '' : 's' }}
                </button>
            @endfor
        </div>
        <small class="quantity-dialog-limit" data-quantity-dialog-limit>
            @if($maxSelectable > 0) Up to {{ $maxSelectable }} ticket{{ $maxSelectable === 1 ? '' : 's' }} is currently available for this category. @else No tickets are currently available for this category. @endif
        </small>
        <button type="button" class="button accent quantity-continue" data-quantity-dialog-continue @disabled($maxSelectable === 0)>Continue</button>
    </div>
</dialog>

<div class="allocation-layout">
    <section class="event-intelligence-panel">
        @if(str_contains(strtolower($event->venue->name), 'unifi arena'))
            @include('items.stadium-map', ['eventItems' => $eventItems, 'item' => $item, 'seatMap' => $seatMap, 'categoryMaps' => $categoryMaps, 'unifiSectionCards' => $unifiSectionCards, 'hasVerifiedUnifiMap' => $hasVerifiedUnifiMap])
        @elseif($isBukitJalil)
            @include('items.stadium-map-national', ['eventItems' => $eventItems, 'item' => $item, 'seatMap' => $seatMap, 'categoryMaps' => $categoryMaps, 'illustrativeSections' => $illustrativeSections, 'nationalTierItems' => $nationalTierItems, 'hasVerifiedNationalMap' => $hasVerifiedNationalMap])
        @else
            <div class="seat-map" aria-label="Illustrative ticket tier guide">
                <div class="map-stage">STAGE</div>
                <div class="map-sections">
                    @foreach($eventItems as $eventItem)
                        <a href="{{ route('items.show', $eventItem) }}" class="map-section {{ $eventItem->is($item) ? 'selected' : '' }}" @if($eventItem->is($item)) aria-current="true" @endif>
                            <span>{{ $eventItem->ticketCategory->name }}</span>
                            <strong>RM {{ number_format($eventItem->price, 2) }}</strong>
                            <small>{{ $eventItem->stock > 0 ? number_format($eventItem->stock).' tickets left' : 'Sold out' }}</small>
                        </a>
                    @endforeach
                </div>
                <small>Illustrative tier guide · not a reserved-seat map</small>
            </div>
        @endif

        <details class="security-tools-drawer">
            <summary><span>Demo &amp; security tools</span><small>Telemetry, adaptive verification and FYP controls</small></summary>
            <div class="security-tools-content">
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
            </div>
        </details>
    </section>

    <section class="purchase-allocation-panel {{ $isUnifi ? 'unifi-selection-layout' : '' }}">
        <div class="ticket-panel-toolbar">
            <div class="tier-list-heading">
                <div><p class="eyebrow">CHOOSE YOUR TICKETS</p><h2>Available options</h2><span>Live category availability</span></div>
                <div class="quantity-selector" data-quantity-selector>
                    <span class="screen-reader-only">How many tickets?</span>
                    <label for="quantity-dropdown">Tickets</label>
                    <button type="button" class="quantity-control-button" data-open-quantity-dialog aria-haspopup="dialog" aria-controls="quantity-dialog" @disabled($maxSelectable === 0)>{{ $maxSelectable > 0 ? '1 ticket' : 'Unavailable' }} <span aria-hidden="true">⌄</span></button>
                    <select id="quantity-dropdown" aria-label="Selected ticket quantity" hidden @disabled($maxSelectable === 0)>
                        @for($quantityOption = 1; $quantityOption <= max(1, $dialogOptionMax); $quantityOption++)
                            <option value="{{ $quantityOption }}" @disabled($quantityOption > $maxSelectable)>{{ $quantityOption }} ticket{{ $quantityOption === 1 ? '' : 's' }}</option>
                        @endfor
                    </select>
                    <button type="button" class="filter-trigger" data-filter-toggle aria-label="Open ticket filters">☷</button>
                </div>
            </div>
            <nav class="ticket-filter-chips" data-ticket-filters aria-label="Filter ticket options">
                @if(! $isUnifi)
                    <button type="button" class="ticket-filter-chip selected" data-ticket-filter="all">All</button>
                    @foreach($eventItems->unique(fn ($eventItem) => $eventItem->ticketCategory->name)->values() as $eventItem)
                        <button type="button" class="ticket-filter-chip" data-ticket-filter="{{ $eventItem->ticketCategory->id }}">{{ $eventItem->ticketCategory->name }}</button>
                    @endforeach
                @endif
            </nav>
        </div>

        <form id="ticket-selection-form" action="{{ route('cart.store', $item) }}" method="POST" class="allocation-purchase-form" data-ticket-price="{{ $item->price }}" data-max-selectable="{{ $maxSelectable }}" data-current-tier-id="{{ $item->ticket_category_id }}" data-event-id="{{ $event->id }}" data-user-id="{{ auth()->id() }}">
            @csrf
            <input id="ticket-quantity" type="number" name="quantity" min="1" max="{{ max(1, $maxSelectable) }}" value="1" @disabled($maxSelectable === 0)>

            <div class="ticket-list-view" data-ticket-list-view>
                @if($isUnifi)
                    <section class="unifi-selection-card" data-unifi-selection-card aria-labelledby="unifi-selection-card-title"
                        data-selection-tier-id="{{ $item->ticket_category_id }}"
                        data-selection-category="{{ $item->ticketCategory->name }}"
                        data-selection-price="{{ number_format((float) $item->price, 2, '.', '') }}"
                        data-selection-stock="{{ (int) $item->stock }}"
                        data-selection-location="{{ $currentUnifiLocation }}"
                        data-selection-seat-fee="{{ number_format((float) $item->ticketCategory->seat_selection_fee, 2, '.', '') }}"
                        data-selection-exact="{{ $item->seat_exact_selection_enabled ? '1' : '0' }}">
                        <div class="unifi-selection-card-heading">
                            <div>
                                <p class="eyebrow">YOUR CURRENT CHOICE</p>
                                <h3 id="unifi-selection-card-title" data-unifi-selection-category>{{ $item->ticketCategory->name }}</h3>
                            </div>
                            <span class="unifi-selection-card-status" data-unifi-selection-status>{{ $item->stock > 0 ? 'Available' : 'Sold out' }}</span>
                        </div>
                        <div class="unifi-selection-card-grid">
                            <div><span>Area</span><strong data-unifi-selection-location>{{ $currentUnifiLocation }}</strong></div>
                            <div><span>Quantity</span><strong data-unifi-selection-quantity>1 ticket</strong></div>
                            <div><span>Price</span><strong data-unifi-selection-price>RM {{ number_format((float) $item->price, 2) }} <small>per ticket</small></strong></div>
                            <div><span>Availability</span><strong data-unifi-selection-availability>{{ number_format((int) $item->stock) }} category tickets</strong></div>
                        </div>
                        <p class="unifi-selection-card-note" data-unifi-selection-note>
                            @if($item->seat_exact_selection_enabled)
                                Exact seats can be chosen in the cart for RM {{ number_format((float) $item->ticketCategory->seat_selection_fee, 2) }} per ticket. Automatic allocation has no seat-choice fee.
                            @elseif($currentUnifiIsStanding || $currentUnifiIsGeneral)
                                This is an entry area. No reserved seat will be issued.
                            @else
                                Seats are allocated within the selected category and confirmed again during checkout.
                            @endif
                        </p>
                        <button class="button accent unifi-selection-card-continue" type="submit" data-continue-button @disabled($maxSelectable === 0)>
                            {{ $maxSelectable > 0 ? 'Continue to cart' : ($item->stock === 0 ? 'Sold out' : 'Account limit reached') }}
                        </button>
                    </section>
                    <details class="unifi-secondary-details">
                        <summary><span>Browse categories and section details</span><small>Optional</small></summary>
                        <div class="unifi-secondary-details-body">
                            <nav class="ticket-filter-chips" data-unifi-secondary-filters aria-label="Filter ticket options">
                                <button type="button" class="ticket-filter-chip selected" data-ticket-filter="all">All categories</button>
                                @foreach($eventItems->unique(fn ($eventItem) => $eventItem->ticketCategory->name)->values() as $eventItem)
                                    <button type="button" class="ticket-filter-chip" data-ticket-filter="{{ $eventItem->ticketCategory->id }}">{{ $eventItem->ticketCategory->name }}</button>
                                @endforeach
                            </nav>
                @endif
                @if($isUnifi && $hasVerifiedUnifiMap)
                    <section class="national-section-results unifi-section-results" data-unifi-section-results aria-labelledby="unifi-section-results-title">
                        <div class="national-section-results-heading">
                            <div><p class="eyebrow">CONFIGURED SECTION OPTIONS</p><h3 id="unifi-section-results-title">Choose from the arena guide</h3></div>
                            <span data-map-filter-status>All mapped sections</span>
                        </div>
                        <p class="national-section-results-note">These options use the configured FYP demo section inventory. Select a section here or on the map to keep the two views in sync.</p>
                        <div class="national-section-card-list" data-unifi-section-card-list role="list">
                            @foreach($unifiSectionCards as $section)
                                <button type="button" class="national-section-card" data-map-section-card data-map-tier-id="{{ $section['category_id'] }}" data-map-section-label="{{ $section['label'] }}" data-map-section-tier="{{ $section['tier'] }}" data-map-section-category="{{ $section['category'] }}" data-map-section-price="{{ number_format($section['price'], 2) }}" data-map-section-stock="{{ $section['stock'] }}" data-map-section-type="{{ $section['type'] }}">
                                    <span class="national-section-card-number">{{ $section['label'] }}</span>
                                    <span class="national-section-card-copy"><strong>{{ $section['category'] }}</strong><small>{{ $section['type'] }} · {{ number_format($section['stock']) }} available in section</small></span>
                                    <span class="national-section-card-price"><strong>RM {{ number_format($section['price'], 0) }}</strong><small>section price</small></span>
                                </button>
                            @endforeach
                        </div>
                        <p class="national-section-results-empty" data-map-section-empty hidden>No numbered sellable sections are configured for this category. Use the matching area or category option below; standing and general-admission tickets do not receive reserved seats.</p>
                    </section>
                @elseif($isUnifi)
                    <section class="unifi-category-summary" aria-label="Unifi Arena category availability">
                        <p class="eyebrow">CATEGORY OPTIONS</p>
                        <h3>Choose a ticket category</h3>
                        <p>Verified Unifi section and seat inventory is not configured for this event. The numbered map is illustrative and filters categories only. Prices and availability below are category-wide.</p>
                    </section>
                @endif
                @if($isBukitJalil && $hasVerifiedNationalMap)
                    <section class="national-section-results" data-national-section-results aria-labelledby="national-section-results-title">
                        <div class="national-section-results-heading">
                            <div><p class="eyebrow">CONFIGURED SECTION OPTIONS</p><h3 id="national-section-results-title">Choose from the stadium guide</h3></div>
                            <span data-map-filter-status>All mapped sections</span>
                        </div>
                        <p class="national-section-results-note">These are configured FYP demo sections with category-specific inventory. Select a section here or on the map; exact seats can be chosen in your cart for reserved categories.</p>
                        <div class="national-section-card-list" data-national-section-card-list role="list">
                            @foreach($nationalSectionCards as $section)
                                <button type="button" class="national-section-card" data-map-section-card data-national-section-card data-map-tier-id="{{ $section['category_id'] }}" data-map-section-label="{{ $section['label'] }}" data-map-section-tier="{{ $section['tier'] }}" data-map-section-category="{{ $section['category'] }}" data-map-section-price="{{ number_format($section['price'], 2) }}" data-map-section-stock="{{ $section['stock'] }}" data-map-section-type="{{ $section['type'] }}">
                                    <span class="national-section-card-number">{{ $section['label'] }}</span>
                                    <span class="national-section-card-copy"><strong>{{ $section['category'] }}</strong><small>{{ $section['type'] }} · {{ number_format($section['stock']) }} available in section</small></span>
                                    <span class="national-section-card-price"><strong>RM {{ number_format($section['price'], 0) }}</strong><small>section price</small></span>
                                </button>
                            @endforeach
                        </div>
                    </section>
                @elseif($isBukitJalil)
                    <section class="national-section-results" data-national-section-results aria-labelledby="national-section-results-title">
                        <div class="national-section-results-heading">
                            <div><p class="eyebrow">SECTION OPTIONS</p><h3 id="national-section-results-title">Choose from the stadium guide</h3></div>
                            <span data-map-filter-status>All illustrative sections</span>
                        </div>
                        <p class="national-section-results-note">These section labels are illustrative until the organiser supplies a verified Bukit Jalil plan. They filter the matching category only; they do not assign an exact location.</p>
                        <div class="national-section-card-list" data-national-section-card-list role="list">
                            @foreach($illustrativeSections as $section)
                                <button type="button" class="national-section-card" data-national-section-card data-map-tier-id="{{ $section['category_id'] }}" data-map-section-label="{{ $section['label'] }}" data-map-section-tier="{{ $section['tier'] }}" data-map-section-category="{{ $section['category'] }}" data-map-section-price="{{ number_format($section['price'], 2) }}" data-map-section-stock="{{ $section['stock'] }}" data-map-section-type="{{ $section['type'] }}">
                                    <span class="national-section-card-number">{{ $section['label'] }}</span>
                                    <span class="national-section-card-copy"><strong>{{ $section['category'] }}</strong><small>{{ $section['type'] }} · exact row/seat not configured</small></span>
                                    <span class="national-section-card-price"><strong>RM {{ number_format($section['price'], 0) }}</strong><small>{{ number_format($section['stock']) }} category tickets</small></span>
                                </button>
                            @endforeach
                        </div>
                    </section>
                @endif
                <div class="ticket-option-list" aria-label="Ticket options" data-ticket-option-list>
                    @foreach($eventItems as $eventItem)
                        @php
                            $tierName = strtolower($eventItem->ticketCategory->name);
                            $hasAssignedSeats = (bool) ($eventItem->seat_selection_enabled ?? false);
                            $hasVerifiedSeatMap = (bool) ($eventItem->seat_exact_selection_enabled ?? false);
                            $isStanding = str_contains($tierName, 'standing') || str_contains($tierName, 'pit');
                            $isGeneral = str_contains($tierName, 'general admission');
                            $configuredZone = filled($eventItem->ticketCategory->allocation_zone) ? $eventItem->ticketCategory->allocation_zone : null;
                            $optionLocation = $hasAssignedSeats
                                ? 'Choose a configured section'
                                : (($configuredZone ?: ($isStanding ? 'Standing area' : ($isGeneral ? 'General admission' : 'Admission area'))).' · No reserved seat');
                            $cardLines = $hasAssignedSeats && $hasVerifiedSeatMap
                                ? ['N tickets together', 'Choose seats in your cart']
                                : ($hasAssignedSeats ? ['Reserved seating', 'Automatic allocation; exact location pending'] : ($isStanding ? ['Standing area'.($configuredZone ? ' · '.$configuredZone : ''), 'No reserved seat · No assigned seat'] : ($isGeneral ? ['General admission'.($configuredZone ? ' · '.$configuredZone : ''), 'No reserved seat · No assigned seat'] : ['Admission category', 'No numbered seat'])));
                            $tierColour = $isStanding ? '#d9563e' : ($isGeneral ? '#4c987f' : '#3677b8');
                        @endphp
                        <a class="ticket-option-card {{ $eventItem->is($item) ? 'selected' : '' }}" href="{{ route('items.show', $eventItem) }}" data-option-card data-tier-option data-tier-filter-id="{{ $eventItem->ticketCategory->id }}" data-tier-stock="{{ $eventItem->stock }}" data-tier-allowance="{{ $eventItem->remaining_purchase_allowance }}" data-option-category="{{ $eventItem->ticketCategory->name }}" data-option-price="{{ number_format((float) $eventItem->price, 2, '.', '') }}" data-option-zone="{{ $configuredZone }}" data-option-location="{{ $optionLocation }}" data-option-seat-fee="{{ number_format((float) $eventItem->ticketCategory->seat_selection_fee, 2, '.', '') }}" data-option-seated="{{ $hasAssignedSeats ? '1' : '0' }}" data-option-exact="{{ $hasVerifiedSeatMap ? '1' : '0' }}" data-option-current="{{ $eventItem->is($item) ? '1' : '0' }}" @if($eventItem->is($item)) aria-current="true" @endif>
                            <span class="ticket-option-thumb" style="--tier-colour:{{ $tierColour }}">
                                @if($event->image_url)<img src="{{ $event->image_url }}" alt="">@else<span aria-hidden="true">◆</span>@endif
                            </span>
                            <span class="ticket-option-copy">
                                <strong>{{ $eventItem->ticketCategory->name }}</strong>
                                <span data-card-line-one>{{ $cardLines[0] }}</span>
                                <span data-card-line-two>{{ $cardLines[1] }}</span>
                                <em class="option-fit-message" data-option-fit-message></em>
                                <b class="tier-stock {{ $eventItem->stock <= 20 ? 'low' : '' }}">{{ $eventItem->stock > 0 ? number_format($eventItem->stock).' left' : 'Sold out' }}</b>
                            </span>
                            <span class="ticket-option-price"><strong>RM {{ number_format($eventItem->price, 0) }}</strong><small>per ticket</small></span>
                        </a>
                    @endforeach
                </div>
                <p class="ticket-list-note">Each ticket gets its own QR e-ticket in My tickets after checkout. <button type="button" class="info-button" title="These are FYP demonstration inclusions, not organizer-promised extras." aria-label="About ticket inclusions">i</button></p>
                @if($isUnifi)
                        </div>
                    </details>
                @endif
            </div>

        </form>
    </section>
</div>

<aside class="sticky-selection-bar" data-selection-summary aria-live="polite">
    <div><span>Selection</span><strong data-selected-count>1 ticket</strong><small data-selected-seats>Seats are chosen in your cart</small></div>
    <div><span>Estimated total</span><strong data-selected-total>RM {{ number_format((float) $item->price, 2) }}</strong><small data-hold-status>Availability rechecked at checkout</small></div>
    @if(! $isUnifi)
        <button class="button accent" form="ticket-selection-form" type="submit" data-continue-button @disabled($maxSelectable === 0)>{{ $maxSelectable > 0 ? 'Continue to cart' : ($item->stock === 0 ? 'Sold out' : 'Account limit reached') }}</button>
    @endif
</aside>
@endsection
@push('scripts')
<script src="{{ asset('js/telemetry.js') }}?v={{ filemtime(public_path('js/telemetry.js')) }}"></script>
<script src="{{ asset('js/seat-selection.js') }}?v={{ filemtime(public_path('js/seat-selection.js')) }}"></script>
<script>
    const allocationSwitcher = document.getElementById('allocation-switcher');
    if (allocationSwitcher) allocationSwitcher.addEventListener('change', function () { window.location.assign(this.value); });
</script>
@endpush
