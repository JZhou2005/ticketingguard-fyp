@php
    $floorTier = $nationalTierItems->get('floor');
    $lowerTier = $nationalTierItems->get('lower');
    $middleTier = $nationalTierItems->get('middle');
    $upperTier = $nationalTierItems->get('upper');
    $rings = [
        ['key' => 'upper', 'item' => $upperTier, 'class' => 'upper', 'geometry' => [286, 278, 252, 244, 'U']],
        ['key' => 'middle', 'item' => $middleTier, 'class' => 'middle', 'geometry' => [244, 238, 214, 208, 'M']],
        ['key' => 'lower', 'item' => $lowerTier, 'class' => 'lower', 'geometry' => [205, 201, 176, 170, 'L']],
    ];
    foreach ($rings as &$ring) {
        $map = $ring['item'] ? ($categoryMaps[$ring['item']->ticket_category_id] ?? []) : [];
        $configured = ($hasVerifiedNationalMap
            && ($map['verified'] ?? false)
            && ($map['allocation_type'] ?? 'reserved') === 'reserved')
            ? ($map['sections'] ?? [])
            : [];
        $shapeCount = $configured ? count($configured) : match ($ring['key']) {
            'upper' => 18,
            'middle' => 14,
            default => 10,
        };
        [$outerX, $outerY, $innerX, $innerY, $prefix] = $ring['geometry'];
        $shapes = \App\Services\StadiumSeatingMap::illustrativeRing($outerX, $outerY, $innerX, $innerY, max(1, $shapeCount), $prefix);
        if ($configured) {
            $ring['sections'] = collect($shapes)->map(function (array $shape, int $index) use ($configured): array {
                return array_merge($shape, $configured[$index]);
            })->all();
            $ring['verified'] = true;
        } else {
            $ring['sections'] = $shapes;
            $ring['verified'] = false;
        }
    }
    unset($ring);
    $floorMap = $floorTier ? ($categoryMaps[$floorTier->ticket_category_id] ?? []) : [];
    $configuredFloorSections = ($hasVerifiedNationalMap
        && ($floorMap['verified'] ?? false)
        && ($floorMap['allocation_type'] ?? 'reserved') === 'reserved')
        ? ($floorMap['sections'] ?? [])
        : [];
    $floorSections = [
        ['label' => 'F01', 'x' => 190, 'y' => 147, 'width' => 58, 'height' => 62],
        ['label' => 'F02', 'x' => 254, 'y' => 132, 'width' => 58, 'height' => 62],
        ['label' => 'F03', 'x' => 318, 'y' => 132, 'width' => 58, 'height' => 62],
        ['label' => 'F04', 'x' => 382, 'y' => 147, 'width' => 58, 'height' => 62],
    ];
    $tierLabels = [
        'floor' => 'VIP / Floor',
        'lower' => 'Lower tier',
        'middle' => 'Middle tier',
        'upper' => 'Upper tier',
    ];
@endphp

<div class="stadium-seat-map national-stadium-map {{ $hasVerifiedNationalMap ? 'has-verified-map' : 'map-is-illustrative' }}" data-map-current-tier-id="{{ $item->ticket_category_id }}" aria-label="Bukit Jalil stadium section guide">
    <div class="stadium-map-heading">
        <div><span>BUKIT JALIL · BTS STADIUM GUIDE</span><h2>Choose a section</h2></div>
        <div class="stadium-map-heading-actions">
            <small>Click or focus a numbered section to filter the matching ticket category.</small>
            <div class="stadium-map-controls" aria-label="Map controls">
                <button type="button" data-map-zoom="out" aria-label="Zoom map out">−</button>
                <button type="button" data-map-zoom="reset" aria-label="Reset map zoom">Reset</button>
                <button type="button" data-map-zoom="in" aria-label="Zoom map in">+</button>
            </div>
        </div>
    </div>

    @if(! $hasVerifiedNationalMap)
        <div class="national-map-data-notice" role="note"><strong>Illustrative section guide</strong><span>Verified BTS section ownership, row labels, and seat inventory are not configured yet. The labels below are visual filters only; no exact section, row, or seat is promised until real Bukit Jalil data is added.</span></div>
    @else
        <div class="national-map-data-notice verified" role="note"><strong>Configured FYP demo map</strong><span>These synthetic event-specific sections are linked to category inventory locally. Replace them with the organiser’s official venue plan before production.</span></div>
    @endif

    <div class="national-map-canvas">
        <svg viewBox="0 0 640 650" role="img" aria-labelledby="national-map-title national-map-description" tabindex="0">
            <title id="national-map-title">Bukit Jalil stadium section guide</title>
            <desc id="national-map-description">{{ $hasVerifiedNationalMap ? 'A configured FYP demo map with category-specific numbered sections and a named floor zone.' : 'A readable horseshoe stadium guide with illustrative floor, lower, middle, and upper tier sections. The labels do not promise exact venue locations.' }}</desc>
            <g data-map-viewport>
                <ellipse class="national-stadium-outline" cx="320" cy="300" rx="300" ry="292" />
                <ellipse class="national-stadium-bowl" cx="320" cy="300" rx="178" ry="170" />

                @foreach($rings as $ring)
                    @if($ring['item'])
                        @foreach($ring['sections'] as $section)
                            @php
                                $isVerifiedSection = ($ring['verified'] ?? false) && isset($section['available']);
                                $sectionPrice = $isVerifiedSection ? number_format((float) $ring['item']->price, 2) : '';
                                $sectionStock = $isVerifiedSection ? (int) $section['available'] : '';
                                $sectionLabelPrefix = $isVerifiedSection ? 'Configured section' : 'Illustrative section';
                                $stockText = $isVerifiedSection ? number_format($sectionStock).' available in section' : number_format((int) $ring['item']->stock).' category tickets';
                            @endphp
                            <a href="#ticket-options" role="button" tabindex="0" data-map-section data-map-tier-id="{{ $ring['item']->ticket_category_id }}" data-map-section-label="{{ $section['label'] }}" data-map-section-tier="{{ $ring['key'] }}" data-map-section-category="{{ $ring['item']->ticketCategory->name }}" data-map-section-price="{{ $sectionPrice }}" data-map-section-stock="{{ $sectionStock }}" data-map-price="{{ number_format((float) $ring['item']->price, 2) }}" data-map-available="{{ (int) $ring['item']->stock }}" data-map-section-type="Reserved seating" aria-label="{{ $sectionLabelPrefix }} {{ $section['label'] }}, {{ $ring['item']->ticketCategory->name }}, {{ $isVerifiedSection ? 'section price RM '.$sectionPrice.', ' : 'category price RM '.number_format((float) $ring['item']->price, 2).', ' }}{{ $stockText }}, reserved seating">
                                <title>{{ $sectionLabelPrefix }} {{ $section['label'] }} · {{ $ring['item']->ticketCategory->name }} · {{ $isVerifiedSection ? 'RM '.$sectionPrice.' · '.$stockText : 'RM '.number_format((float) $ring['item']->price, 2).' · '.$stockText }}</title>
                                <path class="national-stadium-section {{ $ring['class'] }}" d="{{ $section['path'] }}" />
                                <text class="national-stadium-section-label" x="{{ $section['label_x'] }}" y="{{ $section['label_y'] }}" text-anchor="middle" dominant-baseline="middle">{{ $section['label'] }}</text>
                            </a>
                        @endforeach
                    @endif
                @endforeach

                <rect class="national-stadium-stage" x="242" y="35" width="156" height="52" rx="9" />
                <text class="national-stadium-stage-label" x="320" y="66" text-anchor="middle">STAGE</text>

                @if($floorTier && $configuredFloorSections)
                    @foreach($configuredFloorSections as $index => $section)
                        @php
                            $floorPositions = [
                                ['x' => 190, 'y' => 147], ['x' => 254, 'y' => 132],
                                ['x' => 318, 'y' => 132], ['x' => 382, 'y' => 147],
                            ];
                            $position = $floorPositions[$index % count($floorPositions)];
                        @endphp
                        <a href="#ticket-options" role="button" tabindex="0" data-map-section data-map-tier-id="{{ $floorTier->ticket_category_id }}" data-map-section-label="{{ $section['label'] }}" data-map-section-tier="floor" data-map-section-category="{{ $floorTier->ticketCategory->name }}" data-map-section-price="{{ number_format((float) $floorTier->price, 2) }}" data-map-section-stock="{{ (int) ($section['available'] ?? 0) }}" data-map-price="{{ number_format((float) $floorTier->price, 2) }}" data-map-available="{{ (int) $floorTier->stock }}" data-map-section-type="Reserved seating" aria-label="Configured section {{ $section['label'] }}, {{ $floorTier->ticketCategory->name }}, RM {{ number_format((float) $floorTier->price, 2) }}, {{ number_format((int) ($section['available'] ?? 0)) }} available in section, reserved seating">
                            <title>Configured section {{ $section['label'] }} · {{ $floorTier->ticketCategory->name }} · RM {{ number_format((float) $floorTier->price, 2) }} · {{ number_format((int) ($section['available'] ?? 0)) }} available in section</title>
                            <rect class="national-stadium-floor-section" x="{{ $position['x'] }}" y="{{ $position['y'] }}" width="58" height="62" rx="7" />
                            <text class="national-stadium-floor-label" x="{{ $position['x'] + 29 }}" y="{{ $position['y'] + 31 }}" text-anchor="middle" dominant-baseline="middle">{{ $section['label'] }}</text>
                        </a>
                    @endforeach
                    <text class="national-stadium-floor-caption" x="320" y="233" text-anchor="middle">FLOOR / VIP · CONFIGURED</text>
                @elseif($floorTier && $hasVerifiedNationalMap && ! empty($floorMap['zone']))
                    <a href="#ticket-options" role="button" tabindex="0" data-map-section data-map-tier-id="{{ $floorTier->ticket_category_id }}" data-map-section-label="{{ $floorMap['zone'] }}" data-map-section-tier="floor" data-map-section-category="{{ $floorTier->ticketCategory->name }}" data-map-section-price="" data-map-section-stock="" data-map-price="{{ number_format((float) $floorTier->price, 2) }}" data-map-available="{{ (int) $floorTier->stock }}" data-map-section-type="Standing area · No reserved seat" aria-label="Configured zone {{ $floorMap['zone'] }}, {{ $floorTier->ticketCategory->name }}, category price RM {{ number_format((float) $floorTier->price, 2) }}, category-wide stock {{ number_format((int) $floorTier->stock) }}, standing area, no reserved seat">
                        <title>Configured zone {{ $floorMap['zone'] }} · {{ $floorTier->ticketCategory->name }} · Standing area · No reserved seat</title>
                        <rect class="national-stadium-floor-section" x="236" y="142" width="168" height="62" rx="7" />
                        <text class="national-stadium-floor-label" x="320" y="173" text-anchor="middle" dominant-baseline="middle">{{ $floorMap['zone'] }}</text>
                    </a>
                    <text class="national-stadium-floor-caption" x="320" y="233" text-anchor="middle">FLOOR ZONE · NO RESERVED SEAT</text>
                @elseif($floorTier)
                    @foreach($floorSections as $section)
                        <a href="#ticket-options" role="button" tabindex="0" data-map-section data-map-tier-id="{{ $floorTier->ticket_category_id }}" data-map-section-label="{{ $section['label'] }}" data-map-section-tier="floor" data-map-section-category="{{ $floorTier->ticketCategory->name }}" data-map-section-price="{{ number_format((float) $floorTier->price, 2) }}" data-map-section-stock="{{ (int) $floorTier->stock }}" data-map-section-type="Floor / VIP" aria-label="Illustrative floor section {{ $section['label'] }}, {{ $floorTier->ticketCategory->name }}, RM {{ number_format((float) $floorTier->price, 2) }}, {{ number_format((int) $floorTier->stock) }} category tickets">
                            <title>Illustrative floor section {{ $section['label'] }} · {{ $floorTier->ticketCategory->name }} · RM {{ number_format((float) $floorTier->price, 2) }} · {{ number_format((int) $floorTier->stock) }} category tickets</title>
                            <rect class="national-stadium-floor-section" x="{{ $section['x'] }}" y="{{ $section['y'] }}" width="{{ $section['width'] }}" height="{{ $section['height'] }}" rx="7" />
                            <text class="national-stadium-floor-label" x="{{ $section['x'] + ($section['width'] / 2) }}" y="{{ $section['y'] + ($section['height'] / 2) }}" text-anchor="middle" dominant-baseline="middle">{{ $section['label'] }}</text>
                        </a>
                    @endforeach
                    <text class="national-stadium-floor-caption" x="320" y="233" text-anchor="middle">FLOOR / VIP · ILLUSTRATIVE</text>
                @endif

                <text class="national-stadium-center-label" x="320" y="300" text-anchor="middle">FIELD</text>
                <text class="national-stadium-center-sub" x="320" y="322" text-anchor="middle">Section guide</text>
            </g>
        </svg>
        <div class="national-map-direction-labels" aria-hidden="true"><span>STAGE END</span><span>BACK OF STADIUM</span></div>
    </div>

    <div class="stadium-legend national-stadium-legend" aria-label="Stadium tier legend">
        @foreach([
            ['key' => 'floor', 'item' => $floorTier],
            ['key' => 'lower', 'item' => $lowerTier],
            ['key' => 'middle', 'item' => $middleTier],
            ['key' => 'upper', 'item' => $upperTier],
        ] as $zone)
            @if($zone['item'])
                <button type="button" class="stadium-legend-item {{ $zone['item']->is($item) ? 'selected' : '' }}" data-map-tier-filter="{{ $zone['item']->ticket_category_id }}">
                    <span class="legend-swatch {{ $zone['key'] }}" aria-hidden="true"></span>
                    <span><small>{{ $tierLabels[$zone['key']] }}</small><strong>{{ $zone['item']->ticketCategory->name }}</strong><em>RM {{ number_format((float) $zone['item']->price, 2) }} · {{ number_format((int) $zone['item']->stock) }} tickets left</em></span>
                </button>
            @endif
        @endforeach
    </div>

    <p class="stadium-map-selection-detail" data-map-selection-detail aria-live="polite">Select a numbered section to see its category, price, and current category availability.</p>
    @if(! $hasVerifiedNationalMap)
        <p class="stadium-map-disclaimer">Illustrative labels F01–F04, L01–L10, M01–M14, and U01–U18 are not confirmed venue sections. Exact sections, seat numbers, sightlines and venue perks are not assigned by this FYP prototype until verified mapping is configured.</p>
    @else
        <p class="stadium-map-disclaimer">The configured FYP demo section mapping is the source of truth for this local demo. Replace the synthetic sections and seats with organiser-provided venue data before production.</p>
    @endif
</div>
