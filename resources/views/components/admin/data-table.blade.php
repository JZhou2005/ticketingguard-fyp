@props(['label'])
<div class="tg-admin-table-wrap" role="region" aria-label="{{ $label }}" tabindex="0">
    <table class="tg-admin-table">{{ $slot }}</table>
</div>
