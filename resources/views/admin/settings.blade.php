@extends('layouts.app')
@section('title', 'Security thresholds')
@section('head')
<link rel="stylesheet" href="{{ asset('css/admin-ui.css') }}?v={{ filemtime(public_path('css/admin-ui.css')) }}">
@endsection
@section('content')
@php
    $recommendedDefaults = [
        'failed_login_limit' => 5, 'login_attempt_limit' => 10, 'login_window_minutes' => 5,
        'general_request_limit' => 100, 'checkout_request_limit' => 10, 'blacklist_after_rate_limits' => 3,
        'risk_monitor_threshold' => 2, 'risk_throttle_threshold' => 4,
        'risk_challenge_threshold' => 6, 'risk_block_threshold' => 9,
    ];
    $sliderMaximums = [
        'failed_login_limit' => 20, 'login_attempt_limit' => 50, 'login_window_minutes' => 30,
        'general_request_limit' => 500, 'checkout_request_limit' => 50, 'blacklist_after_rate_limits' => 10,
        'risk_monitor_threshold' => 10, 'risk_throttle_threshold' => 10,
        'risk_challenge_threshold' => 10, 'risk_block_threshold' => 10,
    ];
@endphp
<div class="tg-admin-page tg-admin-settings">
    <x-admin.page-header eyebrow="Controlled configuration" title="Security thresholds" description="Review the effect of each setting before saving. Each section saves separately; changes are recorded in the audit log." />
    <nav class="tg-admin-settings-nav" aria-label="Threshold groups">
        @foreach($groupedSettings as $group)<a href="#settings-{{ $group['id'] }}">{{ $group['title'] }}</a>@endforeach
    </nav>
    @foreach($groupedSettings as $group)
        <section class="tg-admin-section" id="settings-{{ $group['id'] }}" aria-labelledby="settings-heading-{{ $group['id'] }}">
            <div class="tg-admin-section-heading">
                <div><p class="tg-admin-eyebrow">{{ sprintf('%02d', $loop->iteration) }} / {{ sprintf('%02d', $groupedSettings->count()) }}</p><h2 id="settings-heading-{{ $group['id'] }}">{{ $group['title'] }}</h2><p>{{ $group['description'] }}</p></div>
                <span class="tg-admin-timestamp">{{ $group['settings']->count() }} controls</span>
            </div>
            @if(in_array($group['id'], ['login', 'traffic', 'risk'], true))
                <div class="tg-admin-preset-row" data-tg-presets>
                    <strong>Suggested presets</strong>
                    @foreach(['relaxed' => 'Relaxed', 'balanced' => 'Balanced', 'strict' => 'Strict', 'custom' => 'Custom'] as $preset => $label)
                        <button type="button" data-tg-preset="{{ $preset }}" aria-pressed="false">{{ $label }}</button>
                    @endforeach
                    <span class="tg-admin-preset-help">A preset fills this section only. Review values, then save.</span>
                </div>
            @endif
            <form method="POST" action="{{ route('admin.settings.update') }}" class="tg-admin-setting-form" data-tg-setting-group="{{ $group['id'] }}">
                @csrf @method('PUT')
                <div class="tg-admin-setting-grid">
                    @foreach($group['settings'] as $setting)
                        @php
                            $displayValue = old('settings.'.$setting->id, $setting->value);
                            $defaultValue = $recommendedDefaults[$setting->key] ?? null;
                            $sliderMax = max((int) ($sliderMaximums[$setting->key] ?? 100), (int) $displayValue);
                        @endphp
                        <div class="tg-admin-setting-card" data-tg-setting-card data-tg-key="{{ $setting->key }}" data-tg-original="{{ $displayValue }}" @if($defaultValue !== null) data-tg-default="{{ $defaultValue }}" @endif>
                            <label for="tg-setting-{{ $setting->id }}">{{ $setting->label }}</label>
                            <div class="tg-admin-setting-controls">
                                <input type="range" min="1" max="{{ $sliderMax }}" step="1" value="{{ $displayValue }}" data-tg-slider aria-label="Adjust {{ $setting->label }}" @disabled(!$setting->is_editable)>
                                <input id="tg-setting-{{ $setting->id }}" type="number" name="settings[{{ $setting->id }}]" min="1" max="10000" step="1" value="{{ $displayValue }}" data-tg-number aria-describedby="tg-effect-{{ $setting->id }}" @disabled(!$setting->is_editable)>
                                <span>{{ $setting->unit }}</span>
                            </div>
                            <p id="tg-effect-{{ $setting->id }}" data-tg-effect>{{ $setting->description }}</p>
                            <span class="tg-admin-field-error" data-tg-error hidden></span>
                            <div class="tg-admin-setting-meta">
                                <span>{{ $defaultValue !== null ? 'Recommended default: '.$defaultValue : 'Installation-specific setting' }}</span>
                                @if($defaultValue !== null && $setting->is_editable)<button type="button" data-tg-reset>Reset to default</button>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
                @if($group['id'] === 'risk')
                    <p class="tg-admin-risk-warning" data-tg-risk-warning hidden role="alert">These risk levels overlap. A low score may immediately block ordinary requests. Review the values carefully before saving.</p>
                @endif
                <x-admin.sticky-save-bar label="change(s) in this section" />
                <div class="form-actions" data-tg-native-save><button class="button accent" type="submit">Save {{ strtolower($group['title']) }}</button></div>
                <div class="tg-admin-section-footer">No changes in this section.</div>
            </form>
        </section>
    @endforeach
    <div class="tg-admin-section">
        <h2>Block durations</h2>
        <p class="muted">Identity-aware block durations are not editable here: a first device or account block lasts 1 hour, a repeat lasts 24 hours; IP escalation lasts 15 minutes, then 1 hour, then 24 hours.</p>
    </div>
    <div class="alert info"><strong>Safety note:</strong> Settings take effect on the next request. If you lower several risk thresholds to the same score, ordinary activity may be blocked.</div>
</div>
<x-admin.confirm-modal />
@endsection
@push('scripts')
<script type="module" src="{{ asset('js/admin-settings.js') }}?v={{ filemtime(public_path('js/admin-settings.js')) }}"></script>
@endpush
