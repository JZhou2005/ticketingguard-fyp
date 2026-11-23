@props(['formId' => null, 'label' => 'unsaved changes'])
<div {{ $attributes->class(['tg-admin-save-bar']) }} hidden>
    <span><strong data-tg-change-count>0</strong> {{ $label }}</span>
    <div class="tg-admin-save-actions">
        <button type="button" class="button" data-tg-discard>Discard</button>
        <button type="submit" class="button accent" @if($formId) form="{{ $formId }}" @endif data-tg-save>Save changes</button>
    </div>
</div>
