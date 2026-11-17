@php
    $stadiumTiers = $eventItems->sortByDesc('price')->values();
    $floorTier = $stadiumTiers->get(0);
    $lowerTier = $stadiumTiers->get(1);
    $middleTier = $stadiumTiers->get(2);
    $upperTier = $stadiumTiers->get(3);

    $zones = [
        // Rear and side sections from the supplied Unifi Arena reference.
        ['item' => $upperTier, 'class' => 'upper', 'label' => '416', 'x' => 84, 'y' => 170, 'w' => 54, 'h' => 42],
        ['item' => $upperTier, 'class' => 'upper', 'label' => '417', 'x' => 84, 'y' => 222, 'w' => 54, 'h' => 42],
        ['item' => $upperTier, 'class' => 'upper', 'label' => '418', 'x' => 84, 'y' => 274, 'w' => 54, 'h' => 42],
        ['item' => $upperTier, 'class' => 'upper', 'label' => '419', 'x' => 84, 'y' => 326, 'w' => 54, 'h' => 42],
        ['item' => $upperTier, 'class' => 'upper', 'label' => '408', 'x' => 582, 'y' => 170, 'w' => 54, 'h' => 42],
        ['item' => $upperTier, 'class' => 'upper', 'label' => '407', 'x' => 582, 'y' => 222, 'w' => 54, 'h' => 42],
        ['item' => $upperTier, 'class' => 'upper', 'label' => '406', 'x' => 582, 'y' => 274, 'w' => 54, 'h' => 42],
        ['item' => $upperTier, 'class' => 'upper', 'label' => '405', 'x' => 582, 'y' => 326, 'w' => 54, 'h' => 42],

        ['item' => $lowerTier, 'class' => 'lower', 'label' => '317', 'x' => 132, 'y' => 170, 'w' => 54, 'h' => 42],
        ['item' => $lowerTier, 'class' => 'lower', 'label' => '318', 'x' => 132, 'y' => 222, 'w' => 54, 'h' => 42],
        ['item' => $lowerTier, 'class' => 'lower', 'label' => '319', 'x' => 132, 'y' => 274, 'w' => 54, 'h' => 42],
        ['item' => $lowerTier, 'class' => 'lower', 'label' => '320', 'x' => 132, 'y' => 326, 'w' => 54, 'h' => 42],
        ['item' => $lowerTier, 'class' => 'lower', 'label' => '308', 'x' => 534, 'y' => 170, 'w' => 54, 'h' => 42],
        ['item' => $lowerTier, 'class' => 'lower', 'label' => '307', 'x' => 534, 'y' => 222, 'w' => 54, 'h' => 42],
        ['item' => $lowerTier, 'class' => 'lower', 'label' => '306', 'x' => 534, 'y' => 274, 'w' => 54, 'h' => 42],
        ['item' => $lowerTier, 'class' => 'lower', 'label' => '305', 'x' => 534, 'y' => 326, 'w' => 54, 'h' => 42],

        ['item' => $middleTier, 'class' => 'middle', 'label' => '321', 'x' => 168, 'y' => 388, 'w' => 58, 'h' => 44],
        ['item' => $middleTier, 'class' => 'middle', 'label' => '322', 'x' => 168, 'y' => 442, 'w' => 58, 'h' => 44],
        ['item' => $middleTier, 'class' => 'middle', 'label' => '323', 'x' => 168, 'y' => 496, 'w' => 58, 'h' => 44],
        ['item' => $middleTier, 'class' => 'middle', 'label' => '304', 'x' => 494, 'y' => 388, 'w' => 58, 'h' => 44],
        ['item' => $middleTier, 'class' => 'middle', 'label' => '303', 'x' => 494, 'y' => 442, 'w' => 58, 'h' => 44],
        ['item' => $middleTier, 'class' => 'middle', 'label' => '302', 'x' => 494, 'y' => 496, 'w' => 58, 'h' => 44],

        ['item' => $lowerTier, 'class' => 'lower', 'label' => '401', 'x' => 238, 'y' => 590, 'w' => 70, 'h' => 44],
        ['item' => $lowerTier, 'class' => 'lower', 'label' => '402', 'x' => 325, 'y' => 614, 'w' => 70, 'h' => 44],
        ['item' => $lowerTier, 'class' => 'lower', 'label' => '403', 'x' => 412, 'y' => 590, 'w' => 70, 'h' => 44],
    ];

    $centreZones = [
        ['item' => $floorTier, 'class' => 'floor', 'label' => 'A1', 'x' => 252, 'y' => 170, 'w' => 62, 'h' => 48],
        ['item' => $floorTier, 'class' => 'floor', 'label' => 'A2', 'x' => 329, 'y' => 170, 'w' => 62, 'h' => 48],
        ['item' => $floorTier, 'class' => 'floor', 'label' => 'A3', 'x' => 406, 'y' => 170, 'w' => 62, 'h' => 48],
        ['item' => $middleTier, 'class' => 'middle', 'label' => 'B1', 'x' => 244, 'y' => 232, 'w' => 70, 'h' => 52],
        ['item' => $middleTier, 'class' => 'middle', 'label' => 'B2', 'x' => 325, 'y' => 232, 'w' => 70, 'h' => 52],
        ['item' => $middleTier, 'class' => 'middle', 'label' => 'B3', 'x' => 406, 'y' => 232, 'w' => 70, 'h' => 52],
        ['item' => $middleTier, 'class' => 'middle', 'label' => 'C1', 'x' => 214, 'y' => 304, 'w' => 70, 'h' => 52],
        ['item' => $middleTier, 'class' => 'middle', 'label' => 'FOM', 'x' => 295, 'y' => 304, 'w' => 130, 'h' => 52],
        ['item' => $middleTier, 'class' => 'middle', 'label' => 'C2', 'x' => 436, 'y' => 304, 'w' => 70, 'h' => 52],
    ];
@endphp

<div class="stadium-seat-map unifi-arena-map" aria-label="Illustrative Unifi Arena ticket-category map">
    <div class="stadium-map-heading">
        <div><span>UNIFI ARENA · KUALA LUMPUR</span><h2>Seat map</h2></div>
        <small>Select a coloured area or ticket tier</small>
    </div>

    <svg viewBox="0 0 720 700" role="img" aria-labelledby="stadium-map-title stadium-map-description">
        <title id="stadium-map-title">Illustrative Unifi Arena seat map</title>
        <desc id="stadium-map-description">A stage at the top, central A, B and C blocks, side sections, and curved lower sections. It is an illustrative ticket-category map, not an exact reserved-seat plan.</desc>

        <rect class="unifi-shell" x="18" y="20" width="684" height="650" rx="14" />
        <path class="unifi-bowl" d="M 204 148 Q 360 92 516 148 L 516 510 Q 360 654 204 510 Z" />
        <rect class="unifi-stage" x="275" y="66" width="170" height="48" rx="4" />
        <text class="unifi-stage-label" x="360" y="96" text-anchor="middle">STAGE</text>

        @foreach($zones as $zone)
            @if($zone['item'])
                <a href="{{ route('items.show', $zone['item']) }}" aria-label="Section {{ $zone['label'] }} · {{ $zone['item']->ticketCategory->name }} · {{ number_format($zone['item']->stock) }} tickets left" @if($zone['item']->is($item)) aria-current="true" @endif>
                    <title>{{ $zone['label'] }} · {{ $zone['item']->ticketCategory->name }} · RM {{ number_format($zone['item']->price, 2) }} · {{ number_format($zone['item']->stock) }} left</title>
                    <rect class="unifi-zone {{ $zone['class'] }} {{ $zone['item']->is($item) ? 'selected' : '' }}" x="{{ $zone['x'] }}" y="{{ $zone['y'] }}" width="{{ $zone['w'] }}" height="{{ $zone['h'] }}" rx="3" />
                    <text class="unifi-zone-label" x="{{ $zone['x'] + ($zone['w'] / 2) }}" y="{{ $zone['y'] + ($zone['h'] / 2) + 4 }}" text-anchor="middle">{{ $zone['label'] }}</text>
                </a>
            @endif
        @endforeach

        @foreach($centreZones as $zone)
            @if($zone['item'])
                <a href="{{ route('items.show', $zone['item']) }}" aria-label="Section {{ $zone['label'] }} · {{ $zone['item']->ticketCategory->name }} · {{ number_format($zone['item']->stock) }} tickets left" @if($zone['item']->is($item)) aria-current="true" @endif>
                    <title>{{ $zone['label'] }} · {{ $zone['item']->ticketCategory->name }} · RM {{ number_format($zone['item']->price, 2) }} · {{ number_format($zone['item']->stock) }} left</title>
                    <rect class="unifi-zone {{ $zone['class'] }} {{ $zone['item']->is($item) ? 'selected' : '' }}" x="{{ $zone['x'] }}" y="{{ $zone['y'] }}" width="{{ $zone['w'] }}" height="{{ $zone['h'] }}" rx="3" />
                    <text class="unifi-zone-label" x="{{ $zone['x'] + ($zone['w'] / 2) }}" y="{{ $zone['y'] + ($zone['h'] / 2) + 4 }}" text-anchor="middle">{{ $zone['label'] }}</text>
                </a>
            @endif
        @endforeach

        <text class="unifi-direction-label" x="360" y="138" text-anchor="middle">FRONT OF STAGE</text>
        <text class="unifi-direction-label" x="360" y="574" text-anchor="middle">REAR / LOWER STAND</text>
    </svg>

    <div class="stadium-legend" aria-label="Unifi Arena ticket tier legend">
        @foreach([
            ['item' => $floorTier, 'class' => 'floor', 'label' => 'Floor / VIP'],
            ['item' => $lowerTier, 'class' => 'lower', 'label' => 'Lower stand'],
            ['item' => $middleTier, 'class' => 'middle', 'label' => 'Middle stand'],
            ['item' => $upperTier, 'class' => 'upper', 'label' => 'Upper stand'],
        ] as $zone)
            @if($zone['item'])
                <a href="{{ route('items.show', $zone['item']) }}" class="stadium-legend-item {{ $zone['item']->is($item) ? 'selected' : '' }}" @if($zone['item']->is($item)) aria-current="true" @endif>
                    <span class="legend-swatch {{ $zone['class'] }}" aria-hidden="true"></span>
                    <span><small>{{ $zone['label'] }}</small><strong>{{ $zone['item']->ticketCategory->name }}</strong><em>RM {{ number_format($zone['item']->price, 2) }} · {{ number_format($zone['item']->stock) }} left</em></span>
                </a>
            @endif
        @endforeach
    </div>

    <p class="stadium-map-disclaimer">Layout inspired by the supplied Unifi Arena reference. Category areas are clickable, but exact sections, seat numbers, sightlines and venue perks are not assigned by this FYP prototype.</p>
</div>
