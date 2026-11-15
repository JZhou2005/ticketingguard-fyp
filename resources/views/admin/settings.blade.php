@extends('layouts.app')
@section('title', 'Security thresholds')
@section('content')
<div class="page-heading">
    <div><p class="eyebrow">CONTROLLED CONFIGURATION</p><h1>Security thresholds</h1><p class="muted">Controls are grouped by purpose. Save each section separately so unrelated settings stay unchanged.</p></div>
</div>
<nav class="settings-jump-nav" aria-label="Threshold groups">
    @foreach($groupedSettings as $group)<a href="#settings-{{ $group['id'] }}">{{ $group['title'] }}</a>@endforeach
</nav>
@foreach($groupedSettings as $group)
    <section class="settings-section" id="settings-{{ $group['id'] }}" aria-labelledby="settings-heading-{{ $group['id'] }}">
        <div class="settings-section-heading"><div><p class="eyebrow">{{ sprintf('%02d', $loop->iteration) }} / {{ sprintf('%02d', $groupedSettings->count()) }}</p><h2 id="settings-heading-{{ $group['id'] }}">{{ $group['title'] }}</h2><p class="muted">{{ $group['description'] }}</p></div><span>{{ $group['settings']->count() }} controls</span></div>
        <form method="POST" action="{{ route('admin.settings.update') }}">@csrf @method('PUT')
            <div class="settings-grid">
                @foreach($group['settings'] as $setting)
                    <label class="setting-card"><span>{{ $setting->label }}</span><div><input type="number" name="settings[{{ $setting->id }}]" value="{{ old('settings.'.$setting->id, $setting->value) }}" min="1" max="10000" @disabled(!$setting->is_editable)><b>{{ $setting->unit }}</b></div><small>{{ $setting->description }}</small></label>
                @endforeach
            </div>
            <div class="form-actions"><button class="button accent" type="submit">Save {{ strtolower($group['title']) }}</button></div>
        </form>
    </section>
@endforeach
<div class="alert info"><strong>Safety note:</strong> Changes take effect on the next request and are recorded in the audit log.</div>
@endsection
