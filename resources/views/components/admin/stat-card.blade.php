@props(['label', 'value', 'context' => null, 'trend' => null, 'points' => [], 'breakdown' => null])
<article {{ $attributes->class(['tg-admin-stat-card']) }}>
    <div class="tg-admin-stat-heading">
        <span class="tg-admin-stat-label">{{ $label }}</span>
        @if($breakdown)
            <span class="tg-admin-stat-help" tabindex="0" aria-label="{{ $breakdown }}">ⓘ<span role="tooltip">{{ $breakdown }}</span></span>
        @endif
    </div>
    <strong class="tg-admin-stat-value">{{ $value }}</strong>
    <div class="tg-admin-stat-foot">
        <span class="tg-admin-stat-context">{{ $context ?? 'Current total' }}</span>
        @if($trend !== null)<span class="tg-admin-stat-trend">{{ $trend }}</span>@endif
    </div>
    @if(count($points) >= 2)
        <svg class="tg-admin-sparkline" viewBox="0 0 100 28" preserveAspectRatio="none" role="img" aria-label="{{ $label }} trend">
            <polyline points="{{ implode(' ', $points) }}" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke" />
        </svg>
    @endif
</article>
