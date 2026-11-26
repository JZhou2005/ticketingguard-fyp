@php
    $allocationType = function ($tier) {
        if (! $tier) {
            return 'unavailable';
        }
        $name = strtolower($tier->ticketCategory->name);
        if (str_contains($name, 'standing') || str_contains($name, 'pit')) {
            return 'standing';
        }
        if (str_contains($name, 'general admission')) {
            return 'general_admission';
        }
        return 'reserved';
    };
    $reservedItems = $eventItems->filter(fn ($tier): bool => $allocationType($tier) === 'reserved')->values();
    $floorTier = $reservedItems->first(fn ($tier): bool => str_contains(strtolower($tier->ticketCategory->name), 'vip')) ?: $reservedItems->get(0);
    $remainingReserved = $reservedItems->reject(fn ($tier): bool => $floorTier && $tier->is($floorTier))->values();
    $lowerTier = $remainingReserved->get(0);
    $middleTier = $remainingReserved->get(1);
    $upperTier = $remainingReserved->get(2);
    $standingTier = $eventItems->first(fn ($tier): bool => $allocationType($tier) === 'standing');
    $generalTier = $eventItems->first(fn ($tier): bool => $allocationType($tier) === 'general_admission');
    $tierLabels = [
        'floor' => 'Floor / VIP',
        'lower' => 'Lower tier',
        'middle' => 'Middle tier',
        'upper' => 'Upper tier',
    ];
    // This is intentionally a small FYP demo seating guide rather than a
    // reproduction of the venue. The only clickable shapes below come from
    // the event's configured category/section data; there is no grey
    // inventory-free background layer to confuse customers.
    $sectionSlots = [
        'A1' => ['tier' => 'floor', 'label' => 'A1', 'x' => 354, 'y' => 212, 'w' => 84, 'h' => 48],
        'A2' => ['tier' => 'floor', 'label' => 'A2', 'x' => 458, 'y' => 212, 'w' => 84, 'h' => 48],
        'A3' => ['tier' => 'floor', 'label' => 'A3', 'x' => 562, 'y' => 212, 'w' => 84, 'h' => 48],
        '401' => ['tier' => 'upper', 'label' => '401', 'x' => 128, 'y' => 304, 'w' => 128, 'h' => 58],
        '403' => ['tier' => 'upper', 'label' => '403', 'x' => 744, 'y' => 304, 'w' => 128, 'h' => 58],
        '402' => ['tier' => 'upper', 'label' => '402', 'x' => 436, 'y' => 454, 'w' => 128, 'h' => 58],
    ];
    $fallbackSectionSlots = [
        ['tier' => 'middle', 'x' => 128, 'y' => 390, 'w' => 128, 'h' => 48],
        ['tier' => 'middle', 'x' => 744, 'y' => 390, 'w' => 128, 'h' => 48],
        ['tier' => 'lower', 'x' => 300, 'y' => 454, 'w' => 110, 'h' => 48],
        ['tier' => 'lower', 'x' => 590, 'y' => 454, 'w' => 110, 'h' => 48],
    ];
    $fallbackSectionIndex = 0;
    $verifiedZones = [];
    foreach ($eventItems as $tierItem) {
        $map = $categoryMaps[$tierItem->ticket_category_id] ?? [];
        if (! ($map['verified'] ?? false) || ($map['allocation_type'] ?? 'reserved') !== 'reserved') {
            continue;
        }
        foreach (($map['sections'] ?? []) as $section) {
            $label = (string) ($section['label'] ?? '');
            if ($label === '') {
                continue;
            }
            $slot = $sectionSlots[$label] ?? null;
            if (! $slot) {
                $slot = $fallbackSectionSlots[$fallbackSectionIndex % count($fallbackSectionSlots)];
                $fallbackSectionIndex++;
                $slot['label'] = $label;
            }
            $verifiedZones[] = [
                'item' => $tierItem,
                'tier' => $slot['tier'],
                'label' => $label,
                'x' => $slot['x'],
                'y' => $slot['y'],
                'w' => $slot['w'],
                'h' => $slot['h'],
                'kind' => 'section',
                'verified' => true,
                'available' => (int) ($section['available'] ?? 0),
                'total' => (int) ($section['total'] ?? 0),
            ];
        }
    }
    $configuredSectionLabels = collect($verifiedZones)->pluck('label')->all();
    $illustrativeGuideSections = collect(['401', '402', '403'])
        ->reject(fn (string $label): bool => in_array($label, $configuredSectionLabels, true))
        ->map(fn (string $label): array => $sectionSlots[$label])
        ->values();
    $zones = [];
    $centreZones = [];
    $namedZones = collect([
        ['item' => $standingTier, 'tier' => 'standing', 'label' => $standingTier?->ticketCategory?->allocation_zone, 'x' => 72, 'y' => 122, 'w' => 250, 'h' => 48, 'kind' => 'zone'],
        ['item' => $generalTier, 'tier' => 'general', 'label' => $generalTier?->ticketCategory?->allocation_zone, 'x' => 678, 'y' => 122, 'w' => 250, 'h' => 48, 'kind' => 'zone'],
    ])->filter(fn (array $zone): bool => $zone['item'] !== null && filled($zone['label']))->values()->all();

    $renderZone = function (array $zone) use ($item, $allocationType) {
        $zoneItem = $zone['item'];
        if (! $zoneItem) {
            return '';
        }
        $categoryName = $zoneItem->ticketCategory->name;
        $price = number_format((float) $zoneItem->price, 2);
        $stock = number_format((int) $zoneItem->stock);
        $allocation = $allocationType($zoneItem);
        $type = match ($allocation) {
            'standing' => 'Standing area · No reserved seat',
            'general_admission' => 'General admission · No reserved seat',
            default => 'Reserved seating',
        };
        $isNamedZone = ($zone['kind'] ?? 'section') === 'zone';
        $isVerifiedSection = ! $isNamedZone && ($zone['verified'] ?? false);
        $labelPrefix = $isVerifiedSection ? 'Section' : ($isNamedZone ? 'Configured zone' : 'Configured area');
        $sectionAvailable = $isVerifiedSection ? (int) ($zone['available'] ?? 0) : null;
        $selected = $zoneItem->is($item);
        $tierUrl = route('items.show', $zoneItem);

        return '<a href="'.$tierUrl.'#ticket-options" role="button" tabindex="0" data-map-section data-map-group="section-'.$zone['label'].'" data-map-tier-id="'.$zoneItem->ticket_category_id.'" data-map-tier-url="'.$tierUrl.'" data-map-available="'.(int) $zoneItem->stock.'" data-map-section-stock="'.($sectionAvailable === null ? '' : $sectionAvailable).'" data-map-price="'.$price.'" data-map-section-price="'.($isVerifiedSection ? $price : '').'" data-map-price-scope="'.($isVerifiedSection ? 'section' : 'category').'" data-map-section-label="'.$zone['label'].'" data-map-section-tier="'.$zone['tier'].'" data-map-section-category="'.e($categoryName).'" data-map-section-type="'.e($type).'" aria-label="'.$labelPrefix.' '.$zone['label'].', '.e($categoryName).', '.($isVerifiedSection ? 'section price RM '.$price.', '.($sectionAvailable ?? 0).' available in section' : 'category price RM '.$price.', category-wide stock '.$stock).', '.e($type).'"'.($selected ? ' aria-current="true"' : '').'>'.
            '<title>'.$labelPrefix.' '.$zone['label'].' · '.e($categoryName).' · '.($isVerifiedSection ? 'section price RM '.$price.' · '.($sectionAvailable ?? 0).' available in section' : 'category price RM '.$price.' · category-wide stock '.$stock).' · '.e($type).'</title>'.
            '<rect class="unifi-zone '.$zone['tier'].'" x="'.$zone['x'].'" y="'.$zone['y'].'" width="'.$zone['w'].'" height="'.$zone['h'].'" rx="8" />'.
            '<text class="unifi-zone-label" x="'.($zone['x'] + ($zone['w'] / 2)).'" y="'.($zone['y'] + ($zone['h'] / 2) + 6).'" text-anchor="middle">'.$zone['label'].'</text>'.
            '</a>';
    };
@endphp

<div class="stadium-seat-map unifi-arena-map {{ $hasVerifiedUnifiMap ? 'has-verified-map' : 'map-is-illustrative' }}" data-map-current-tier-id="{{ $item->ticket_category_id }}" aria-label="{{ $hasVerifiedUnifiMap ? 'Configured Unifi Arena demo ticket-category map' : 'Illustrative Unifi Arena ticket-category map' }}">
    <div class="stadium-map-heading">
        <div><span>UNIFI ARENA · KUALA LUMPUR</span><h2>FYP demo seating guide</h2></div>
        <div class="stadium-map-heading-actions">
            <small>Choose a configured area. The guide is a simple schematic, not an official venue plan.</small>
            <div class="stadium-map-controls" aria-label="Map controls">
                <button type="button" data-map-zoom="out" aria-label="Zoom map out">−</button>
                <button type="button" data-map-zoom="reset" aria-label="Reset map zoom">Reset</button>
                <button type="button" data-map-zoom="in" aria-label="Zoom map in">+</button>
            </div>
        </div>
    </div>

    @if(! $hasVerifiedUnifiMap)
        <details class="unifi-map-notice">
            <summary><span class="unifi-map-notice-icon" aria-hidden="true">i</span><strong>Illustrative map</strong><span>Verified section and seat data is not configured</span><span class="unifi-map-notice-chevron" aria-hidden="true">⌄</span></summary>
            <p>The numbered labels are visual category filters only. They do not guarantee the exact section, row, seat, entrance, or sightline. To make this map real, configure verified category-to-section ownership, row/seat inventory, and the event’s standing or general-admission zones.</p>
        </details>
    @else
        <div class="national-map-data-notice verified" role="note"><strong>FYP demo seating guide</strong><span>Configured areas are interactive. Grey 401–403 sections are illustrative only when this event has no matching inventory.</span></div>
    @endif

    <div class="unifi-map-canvas">
        <svg viewBox="0 0 1000 620" preserveAspectRatio="xMidYMid meet" role="img" aria-labelledby="unifi-map-title unifi-map-description" tabindex="0">
            <title id="unifi-map-title">FYP demo seating guide for Unifi Arena</title>
            <desc id="unifi-map-description">A simple event-specific guide with a top-centre stage, configured VIP and admission areas, configured A sections, and configured 401, 402, and 403 sections. It is not an official venue plan.</desc>
            <g data-map-viewport>
                <rect class="unifi-shell" x="22" y="22" width="956" height="576" rx="28" />
                <path class="unifi-bowl" d="M 88 198 Q 112 78 260 62 L 740 62 Q 888 78 912 198 L 912 454 Q 888 546 740 566 L 260 566 Q 112 546 88 454 Z" />
                <rect class="unifi-stage" x="385" y="52" width="230" height="62" rx="10" />
                <text class="unifi-stage-label" x="500" y="90" text-anchor="middle">STAGE</text>
                <rect class="unifi-floor-core" x="292" y="172" width="416" height="274" rx="28" />
                <text class="unifi-floor-label" x="500" y="382" text-anchor="middle">FLOOR / EVENT AREA</text>

                @foreach($illustrativeGuideSections as $guideSection)
                    <g class="unifi-guide-section unconfigured" role="group" aria-label="Section {{ $guideSection['label'] }}, not configured for this event">
                        <title>Section {{ $guideSection['label'] }} · not configured for this event</title>
                        <rect class="unifi-zone unconfigured" x="{{ $guideSection['x'] }}" y="{{ $guideSection['y'] }}" width="{{ $guideSection['w'] }}" height="{{ $guideSection['h'] }}" rx="8" />
                        <text class="unifi-zone-label unconfigured-label" x="{{ $guideSection['x'] + ($guideSection['w'] / 2) }}" y="{{ $guideSection['y'] + ($guideSection['h'] / 2) + 6 }}" text-anchor="middle">{{ $guideSection['label'] }}</text>
                    </g>
                @endforeach

                @foreach($zones as $zone)
                    {!! $renderZone($zone) !!}
                @endforeach
                @foreach($centreZones as $zone)
                    {!! $renderZone($zone) !!}
                @endforeach
                @if($hasVerifiedUnifiMap)
                    @foreach($verifiedZones as $zone)
                        {!! $renderZone($zone) !!}
                    @endforeach
                @endif
                @foreach($namedZones as $zone)
                    {!! $renderZone($zone) !!}
                @endforeach

                <text class="unifi-direction-label" x="500" y="194" text-anchor="middle">FRONT OF STAGE</text>
                <rect class="unifi-foh" x="425" y="536" width="150" height="24" rx="5" />
                <text class="unifi-venue-label" x="500" y="552" text-anchor="middle">FOH</text>
                <text class="unifi-direction-label" x="500" y="578" text-anchor="middle">REAR / LOWER STAND</text>
                <text class="unifi-bowl-label" x="500" y="592" text-anchor="middle">FYP DEMO SEATING GUIDE · NOT OFFICIAL VENUE PLAN</text>
            </g>
        </svg>
    </div>
    <p class="unifi-map-scroll-hint">Swipe horizontally to view the full arena guide.</p>

    <div class="stadium-legend unifi-stadium-legend" aria-label="Unifi Arena ticket category legend">
        @foreach([
            ['item' => $floorTier, 'class' => 'floor', 'label' => 'Floor / VIP'],
            ['item' => $lowerTier, 'class' => 'lower', 'label' => 'Reserved sections'],
            ['item' => $middleTier, 'class' => 'middle', 'label' => 'Reserved sections'],
            ['item' => $standingTier, 'class' => 'standing', 'label' => 'Standing zone'],
            ['item' => $generalTier, 'class' => 'general', 'label' => 'General admission'],
        ] as $legend)
            @if($legend['item'])
                <button type="button" class="stadium-legend-item {{ $legend['item']->is($item) ? 'selected' : '' }}" data-map-tier-filter="{{ $legend['item']->ticket_category_id }}">
                    <span class="legend-swatch {{ $legend['class'] }}" aria-hidden="true"></span>
                    <span><small>{{ $legend['label'] }}</small><strong>{{ $legend['item']->ticketCategory->name }}</strong><em>RM {{ number_format((float) $legend['item']->price, 2) }} · {{ number_format((int) $legend['item']->stock) }} category-wide stock</em></span>
                </button>
            @endif
        @endforeach
    </div>

    <p class="stadium-map-selection-detail" data-map-selection-detail aria-live="polite">Select a numbered section or named zone to see its category, price scope, quantity, and current availability.</p>
    @if(! $hasVerifiedUnifiMap)
        <p class="stadium-map-disclaimer">Illustrative labels A/B/C, 300-level, and 400-level are visual filters only. Exact Unifi section, row, seat, sightline, entrance, and venue-perk data must be configured before the system can promise a precise location.</p>
    @else
        <p class="stadium-map-disclaimer">The configured event mapping and seat inventory remain the source of truth for checkout. Grey numbered sections are guide positions only and cannot be selected unless this event has verified inventory for them.</p>
    @endif
</div>
