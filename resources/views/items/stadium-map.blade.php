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
    // The grey guide is a visual-only venue reference. It is deliberately
    // separate from sellable inventory: no guide tile receives map data attrs.
    // Coordinates are kept in one 1000 x 620 viewBox so the SVG can preserve
    // its aspect ratio without a second scale transform or clipped labels.
    $visualSlots = [
        ['tier' => 'upper', 'label' => '419', 'x' => 130, 'y' => 174, 'w' => 105, 'h' => 38],
        ['tier' => 'upper', 'label' => '418', 'x' => 250, 'y' => 174, 'w' => 105, 'h' => 38],
        ['tier' => 'upper', 'label' => '417', 'x' => 370, 'y' => 174, 'w' => 105, 'h' => 38],
        ['tier' => 'upper', 'label' => '416', 'x' => 490, 'y' => 174, 'w' => 105, 'h' => 38],
        ['tier' => 'upper', 'label' => '415', 'x' => 610, 'y' => 174, 'w' => 105, 'h' => 38],
        ['tier' => 'upper', 'label' => '414', 'x' => 730, 'y' => 174, 'w' => 105, 'h' => 38],
        ['tier' => 'upper', 'label' => '420', 'x' => 70, 'y' => 232, 'w' => 100, 'h' => 38],
        ['tier' => 'upper', 'label' => '401', 'x' => 70, 'y' => 282, 'w' => 100, 'h' => 38],
        ['tier' => 'upper', 'label' => '402', 'x' => 70, 'y' => 332, 'w' => 100, 'h' => 38],
        ['tier' => 'upper', 'label' => '403', 'x' => 70, 'y' => 382, 'w' => 100, 'h' => 38],
        ['tier' => 'upper', 'label' => '404', 'x' => 70, 'y' => 432, 'w' => 100, 'h' => 38],
        ['tier' => 'upper', 'label' => '413', 'x' => 830, 'y' => 232, 'w' => 100, 'h' => 38],
        ['tier' => 'upper', 'label' => '412', 'x' => 830, 'y' => 282, 'w' => 100, 'h' => 38],
        ['tier' => 'upper', 'label' => '411', 'x' => 830, 'y' => 332, 'w' => 100, 'h' => 38],
        ['tier' => 'upper', 'label' => '410', 'x' => 830, 'y' => 382, 'w' => 100, 'h' => 38],
        ['tier' => 'upper', 'label' => '409', 'x' => 830, 'y' => 432, 'w' => 100, 'h' => 38],
        ['tier' => 'upper', 'label' => '405', 'x' => 250, 'y' => 492, 'w' => 105, 'h' => 38],
        ['tier' => 'upper', 'label' => '406', 'x' => 370, 'y' => 492, 'w' => 105, 'h' => 38],
        ['tier' => 'upper', 'label' => '407', 'x' => 490, 'y' => 492, 'w' => 105, 'h' => 38],
        ['tier' => 'upper', 'label' => '408', 'x' => 610, 'y' => 492, 'w' => 105, 'h' => 38],
        ['tier' => 'middle', 'label' => '321', 'x' => 188, 'y' => 230, 'w' => 78, 'h' => 32],
        ['tier' => 'middle', 'label' => '320', 'x' => 188, 'y' => 272, 'w' => 78, 'h' => 32],
        ['tier' => 'middle', 'label' => '319', 'x' => 188, 'y' => 314, 'w' => 78, 'h' => 32],
        ['tier' => 'middle', 'label' => '318', 'x' => 188, 'y' => 356, 'w' => 78, 'h' => 32],
        ['tier' => 'middle', 'label' => '317', 'x' => 734, 'y' => 230, 'w' => 78, 'h' => 32],
        ['tier' => 'middle', 'label' => '316', 'x' => 734, 'y' => 272, 'w' => 78, 'h' => 32],
        ['tier' => 'middle', 'label' => '315', 'x' => 734, 'y' => 314, 'w' => 78, 'h' => 32],
        ['tier' => 'middle', 'label' => '314', 'x' => 734, 'y' => 356, 'w' => 78, 'h' => 32],
        ['tier' => 'middle', 'label' => '313', 'x' => 290, 'y' => 446, 'w' => 78, 'h' => 32],
        ['tier' => 'middle', 'label' => '312', 'x' => 382, 'y' => 446, 'w' => 78, 'h' => 32],
        ['tier' => 'middle', 'label' => '311', 'x' => 474, 'y' => 446, 'w' => 78, 'h' => 32],
        ['tier' => 'middle', 'label' => '310', 'x' => 566, 'y' => 446, 'w' => 78, 'h' => 32],
        ['tier' => 'middle', 'label' => '309', 'x' => 658, 'y' => 446, 'w' => 78, 'h' => 32],
        ['tier' => 'lower', 'label' => '206', 'x' => 262, 'y' => 242, 'w' => 66, 'h' => 30],
        ['tier' => 'lower', 'label' => '207', 'x' => 262, 'y' => 280, 'w' => 66, 'h' => 30],
        ['tier' => 'lower', 'label' => '208', 'x' => 262, 'y' => 318, 'w' => 66, 'h' => 30],
        ['tier' => 'lower', 'label' => '205', 'x' => 672, 'y' => 242, 'w' => 66, 'h' => 30],
        ['tier' => 'lower', 'label' => '209', 'x' => 672, 'y' => 280, 'w' => 66, 'h' => 30],
        ['tier' => 'lower', 'label' => '210', 'x' => 672, 'y' => 318, 'w' => 66, 'h' => 30],
        ['tier' => 'lower', 'label' => '203', 'x' => 360, 'y' => 410, 'w' => 78, 'h' => 32],
        ['tier' => 'lower', 'label' => '204', 'x' => 461, 'y' => 410, 'w' => 78, 'h' => 32],
        ['tier' => 'lower', 'label' => '202', 'x' => 562, 'y' => 410, 'w' => 78, 'h' => 32],
    ];
    $activeSlots = [
        'A1' => ['tier' => 'floor', 'label' => 'A1', 'x' => 354, 'y' => 258, 'w' => 84, 'h' => 42],
        'A2' => ['tier' => 'floor', 'label' => 'A2', 'x' => 458, 'y' => 258, 'w' => 84, 'h' => 42],
        'A3' => ['tier' => 'floor', 'label' => 'A3', 'x' => 562, 'y' => 258, 'w' => 84, 'h' => 42],
    ];
    $visualSlotByLabel = $activeSlots;
    foreach ($visualSlots as $slot) {
        $visualSlotByLabel[(string) $slot['label']] = $slot;
    }
    $configuredSectionLabels = [];
    foreach ($categoryMaps as $map) {
        if (! ($map['verified'] ?? false)) {
            continue;
        }
        foreach (($map['sections'] ?? []) as $section) {
            if (isset($section['label'])) {
                $configuredSectionLabels[(string) $section['label']] = true;
            }
        }
    }
    $illustrativeSections = array_values(array_filter(
        $visualSlots,
        fn (array $section): bool => ! isset($configuredSectionLabels[(string) $section['label']]),
    ));
    // Unverified events retain three category-filter examples for backwards
    // compatibility, while verified events render only configured sections.
    $zones = [];
    $centreZones = array_map(
        fn (array $slot): array => array_merge($slot, ['item' => $floorTier, 'kind' => 'section']),
        array_values($activeSlots),
    );
    $namedZones = [
        ['item' => $standingTier, 'tier' => 'standing', 'label' => $standingTier?->ticketCategory?->allocation_zone ?: 'VIP STANDING ZONE', 'x' => 60, 'y' => 108, 'w' => 260, 'h' => 38, 'kind' => 'zone'],
        ['item' => $generalTier, 'tier' => 'general', 'label' => $generalTier?->ticketCategory?->allocation_zone ?: 'GENERAL ADMISSION ZONE', 'x' => 680, 'y' => 108, 'w' => 260, 'h' => 38, 'kind' => 'zone'],
    ];

    $verifiedZones = [];
    if ($hasVerifiedUnifiMap) {
        $fallbackSlots = [
            [250, 242, 84, 42], [666, 242, 84, 42], [250, 300, 84, 42], [666, 300, 84, 42],
            [250, 358, 84, 42], [666, 358, 84, 42], [330, 452, 84, 42], [586, 452, 84, 42],
        ];
        $fallbackIndex = 0;
        foreach ($eventItems as $tierItem) {
            $map = $categoryMaps[$tierItem->ticket_category_id] ?? [];
            if (! ($map['verified'] ?? false) || ($map['allocation_type'] ?? 'reserved') !== 'reserved') {
                continue;
            }
            foreach ($map['sections'] as $section) {
                $label = (string) $section['label'];
                $slot = $visualSlotByLabel[$label] ?? null;
                if (! $slot) {
                    $slot = $fallbackSlots[$fallbackIndex % count($fallbackSlots)];
                    $fallbackIndex++;
                    $slot = ['tier' => preg_match('/^4/', $label) === 1 ? 'upper' : 'middle', 'label' => $label, 'x' => $slot[0], 'y' => $slot[1], 'w' => $slot[2], 'h' => $slot[3]];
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
        $zones = [];
        $centreZones = [];
    }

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
        $labelPrefix = $isVerifiedSection
            ? 'Section'
            : ($isNamedZone && filled($zoneItem->allocation_zone) ? 'Configured zone' : ($isNamedZone ? 'Illustrative zone' : 'Illustrative section'));
        $sectionAvailable = $isVerifiedSection ? (int) ($zone['available'] ?? 0) : null;
        $selected = $zoneItem->is($item);

        return '<a href="#ticket-options" role="button" tabindex="0" data-map-section data-map-group="section-'.$zone['label'].'" data-map-tier-id="'.$zoneItem->ticket_category_id.'" data-map-available="'.(int) $zoneItem->stock.'" data-map-section-stock="'.($sectionAvailable === null ? '' : $sectionAvailable).'" data-map-price="'.$price.'" data-map-section-price="'.($isVerifiedSection ? $price : '').'" data-map-price-scope="'.($isVerifiedSection ? 'section' : 'category').'" data-map-section-label="'.$zone['label'].'" data-map-section-tier="'.$zone['tier'].'" data-map-section-category="'.e($categoryName).'" data-map-section-type="'.e($type).'" aria-label="'.$labelPrefix.' '.$zone['label'].', '.e($categoryName).', '.($isVerifiedSection ? 'section price RM '.$price.', '.($sectionAvailable ?? 0).' available in section' : 'category price RM '.$price.', category-wide stock '.$stock).', '.e($type).'"'.($selected ? ' aria-current="true"' : '').'>'.
            '<title>'.$labelPrefix.' '.$zone['label'].' · '.e($categoryName).' · '.($isVerifiedSection ? 'section price RM '.$price.' · '.($sectionAvailable ?? 0).' available in section' : 'category price RM '.$price.' · category-wide stock '.$stock).' · '.e($type).'</title>'.
            '<rect class="unifi-zone '.$zone['tier'].'" x="'.$zone['x'].'" y="'.$zone['y'].'" width="'.$zone['w'].'" height="'.$zone['h'].'" rx="8" />'.
            '<text class="unifi-zone-label" x="'.($zone['x'] + ($zone['w'] / 2)).'" y="'.($zone['y'] + ($zone['h'] / 2) + 6).'" text-anchor="middle">'.$zone['label'].'</text>'.
            '</a>';
    };
@endphp

<div class="stadium-seat-map unifi-arena-map {{ $hasVerifiedUnifiMap ? 'has-verified-map' : 'map-is-illustrative' }}" data-map-current-tier-id="{{ $item->ticket_category_id }}" aria-label="{{ $hasVerifiedUnifiMap ? 'Configured Unifi Arena demo ticket-category map' : 'Illustrative Unifi Arena ticket-category map' }}">
    <div class="stadium-map-heading">
        <div><span>UNIFI ARENA · KUALA LUMPUR</span><h2>Choose a section</h2></div>
        <div class="stadium-map-heading-actions">
            <small>Tap, click, or focus a numbered section to filter the matching ticket category.</small>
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
        <div class="national-map-data-notice verified" role="note"><strong>Configured FYP demo map</strong><span>Demo sections and seats are mapped consistently for this project; replace them with the organiser's official plan before production.</span></div>
    @endif

    <div class="unifi-map-canvas">
        <svg viewBox="0 0 1000 620" preserveAspectRatio="xMidYMid meet" role="img" aria-labelledby="unifi-map-title unifi-map-description" tabindex="0">
            <title id="unifi-map-title">{{ $hasVerifiedUnifiMap ? 'Configured Unifi Arena demo section guide' : 'Illustrative Unifi Arena section guide' }}</title>
            <desc id="unifi-map-description">{{ $hasVerifiedUnifiMap ? 'A configured FYP demo arena guide with a central stage, venue areas, and event-specific demo sections linked to reserved-seat inventory.' : 'A dark navy arena guide with a central stage, suite and media areas, central floor blocks, and illustrative numbered 300 and 400 level sections. It is not a verified reserved-seat plan.' }}</desc>
            <g data-map-viewport>
                <rect class="unifi-shell" x="22" y="22" width="956" height="576" rx="28" />
                <path class="unifi-bowl" d="M 82 184 Q 104 62 252 52 L 748 52 Q 896 62 918 184 L 918 460 Q 896 568 748 580 L 252 580 Q 104 568 82 460 Z" />
                <rect class="unifi-stage" x="385" y="48" width="230" height="54" rx="9" />
                <text class="unifi-stage-label" x="500" y="82" text-anchor="middle">STAGE</text>
                <rect class="unifi-suite" x="360" y="112" width="280" height="25" rx="6" />
                <text class="unifi-venue-label" x="500" y="129" text-anchor="middle">SUITE · ILLUSTRATIVE</text>
                <rect class="unifi-media" x="390" y="146" width="220" height="22" rx="5" />
                <text class="unifi-venue-label" x="500" y="161" text-anchor="middle">MEDIA</text>
                <rect class="unifi-floor-core" x="330" y="230" width="340" height="190" rx="24" />
                <text class="unifi-floor-label" x="500" y="366" text-anchor="middle">FLOOR / EVENT AREA</text>

                @foreach($illustrativeSections as $section)
                    <g class="unifi-illustrative-section" aria-hidden="true">
                        <rect class="unifi-illustrative-zone {{ $section['tier'] }}" x="{{ $section['x'] }}" y="{{ $section['y'] }}" width="{{ $section['w'] }}" height="{{ $section['h'] }}" rx="7" />
                        <text class="unifi-illustrative-label" x="{{ $section['x'] + ($section['w'] / 2) }}" y="{{ $section['y'] + ($section['h'] / 2) + 5 }}" text-anchor="middle">{{ $section['label'] }}</text>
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

                <text class="unifi-direction-label" x="500" y="218" text-anchor="middle">FRONT OF STAGE</text>
                <rect class="unifi-foh" x="425" y="536" width="150" height="24" rx="5" />
                <text class="unifi-venue-label" x="500" y="552" text-anchor="middle">FOH</text>
                <text class="unifi-direction-label" x="500" y="578" text-anchor="middle">REAR / LOWER STAND</text>
                <text class="unifi-bowl-label" x="500" y="592" text-anchor="middle">{{ $hasVerifiedUnifiMap ? 'CONFIGURED FYP DEMO SEAT PLAN' : 'SECTION GUIDE · NOT A VERIFIED SEAT PLAN' }}</text>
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
        <p class="stadium-map-disclaimer">The configured FYP demo mapping and seat inventory are the source of truth for this local demonstration. Replace the synthetic sections with the organiser's official plan before production.</p>
    @endif
</div>
