@props(['eyebrow' => null, 'title', 'description' => null])
<header class="tg-admin-page-header">
    <div>
        @if($eyebrow)<p class="tg-admin-eyebrow">{{ $eyebrow }}</p>@endif
        <h1>{{ $title }}</h1>
        @if($description)<p class="tg-admin-page-description">{{ $description }}</p>@endif
    </div>
    @if(isset($actions))<div class="tg-admin-page-actions">{{ $actions }}</div>@endif
</header>
