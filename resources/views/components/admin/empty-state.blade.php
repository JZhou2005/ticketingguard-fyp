@props(['title', 'description' => null])
<div class="tg-admin-empty" role="status">
    <span class="tg-admin-empty-icon" aria-hidden="true">◇</span>
    <strong>{{ $title }}</strong>
    @if($description)<p>{{ $description }}</p>@endif
    {{ $slot }}
</div>
