@php
    $stadiumTiers = $eventItems->sortByDesc('price')->values();
    $floorTier = $stadiumTiers->get(0);
    $lowerTier = $stadiumTiers->get(1);
    $middleTier = $stadiumTiers->get(2);
    $upperTier = $stadiumTiers->get(3);
@endphp
<div class="stadium-seat-map" aria-label="Illustrative Bukit Jalil stadium ticket-category map">
    <div class="stadium-map-heading"><div><span>BUKIT JALIL · STADIUM GUIDE</span><h2>Explore the stadium</h2></div><small>Select a coloured area or ticket tier</small></div>
    <svg viewBox="0 0 640 650" role="img" aria-labelledby="stadium-map-title stadium-map-description">
        <title id="stadium-map-title">Illustrative stadium seating categories</title>
        <desc id="stadium-map-description">A horseshoe layout with stage and four ticket category zones. It is not an exact seat map.</desc>
        <ellipse class="stadium-outline" cx="320" cy="300" rx="288" ry="285" />
        <ellipse class="stadium-floor" cx="320" cy="300" rx="161" ry="159" />

        @foreach([
            ['item' => $upperTier, 'class' => 'upper', 'paths' => \App\Services\StadiumSeatingMap::ring(276, 273, 246, 242, 28)],
            ['item' => $middleTier, 'class' => 'middle', 'paths' => \App\Services\StadiumSeatingMap::ring(240, 236, 210, 205, 24)],
            ['item' => $lowerTier, 'class' => 'lower', 'paths' => \App\Services\StadiumSeatingMap::ring(204, 199, 170, 167, 20)],
        ] as $ring)
            @if($ring['item'])
                @foreach($ring['paths'] as $path)
                    <a href="{{ route('items.show', $ring['item']) }}" aria-label="{{ $ring['item']->ticketCategory->name }}, {{ number_format($ring['item']->stock) }} tickets left" @if($ring['item']->is($item)) aria-current="true" @endif>
                        <title>{{ $ring['item']->ticketCategory->name }} · RM {{ number_format($ring['item']->price, 2) }} · {{ number_format($ring['item']->stock) }} left</title>
                        <path class="stadium-sector {{ $ring['class'] }} {{ $ring['item']->is($item) ? 'selected' : '' }}" d="{{ $path }}" />
                    </a>
                @endforeach
            @endif
        @endforeach

        <rect class="stadium-stage" x="248" y="38" width="144" height="57" rx="10" />
        <text class="stadium-stage-label" x="320" y="72" text-anchor="middle">STAGE</text>

        @if($floorTier)
            <a href="{{ route('items.show', $floorTier) }}" aria-label="{{ $floorTier->ticketCategory->name }}, {{ number_format($floorTier->stock) }} tickets left" @if($floorTier->is($item)) aria-current="true" @endif>
                <title>{{ $floorTier->ticketCategory->name }} · RM {{ number_format($floorTier->price, 2) }} · {{ number_format($floorTier->stock) }} left</title>
                <rect class="stadium-vip {{ $floorTier->is($item) ? 'selected' : '' }}" x="237" y="145" width="166" height="122" rx="26" />
                <text class="stadium-vip-label" x="320" y="199" text-anchor="middle">VIP / FLOOR</text>
                <text class="stadium-vip-count" x="320" y="225" text-anchor="middle">{{ number_format($floorTier->stock) }} left</text>
            </a>
        @endif
        <text class="stadium-floor-label" x="320" y="322" text-anchor="middle">ILLUSTRATIVE FLOOR</text>
        <text class="stadium-floor-sub" x="320" y="346" text-anchor="middle">Choose a section to compare tiers</text>
    </svg>
    <div class="stadium-legend" aria-label="Stadium tier legend">
        @foreach([
            ['item' => $floorTier, 'class' => 'floor', 'label' => 'VIP / floor'],
            ['item' => $lowerTier, 'class' => 'lower', 'label' => 'Lower tier'],
            ['item' => $middleTier, 'class' => 'middle', 'label' => 'Middle tier'],
            ['item' => $upperTier, 'class' => 'upper', 'label' => 'Upper tier'],
        ] as $zone)
            @if($zone['item'])
                <a href="{{ route('items.show', $zone['item']) }}" class="stadium-legend-item {{ $zone['item']->is($item) ? 'selected' : '' }}" @if($zone['item']->is($item)) aria-current="true" @endif>
                    <span class="legend-swatch {{ $zone['class'] }}" aria-hidden="true"></span>
                    <span><small>{{ $zone['label'] }}</small><strong>{{ $zone['item']->ticketCategory->name }}</strong><em>RM {{ number_format($zone['item']->price, 2) }} · {{ number_format($zone['item']->stock) }} left</em></span>
                </a>
            @endif
        @endforeach
    </div>
    <p class="stadium-map-disclaimer">Illustrative category zones only. Exact sections, seat numbers, sightlines and venue perks are not assigned by this FYP prototype.</p>
</div>
