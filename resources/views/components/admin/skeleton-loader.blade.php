@props(['lines' => 3])
<div class="tg-admin-skeleton" role="status" aria-label="Loading">
    @for($line = 0; $line < min(max((int) $lines, 1), 8); $line++)<span></span>@endfor
</div>
