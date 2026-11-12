@extends('layouts.app')
@section('title', 'Security thresholds')
@section('content')
<div class="page-heading"><div><p class="eyebrow">CONTROLLED CONFIGURATION</p><h1>Security thresholds</h1><p class="muted">Only bounded numeric controls are exposed to reduce administrator misconfiguration.</p></div></div>
<form method="POST" action="{{ route('admin.settings.update') }}">@csrf @method('PUT')<section class="settings-grid">@foreach($settings as $setting)<label class="setting-card"><span>{{ $setting->label }}</span><div><input type="number" name="settings[{{ $setting->id }}]" value="{{ $setting->value }}" min="1" max="10000" @disabled(!$setting->is_editable)><b>{{ $setting->unit }}</b></div><small>{{ $setting->description }}</small></label>@endforeach</section><div class="form-actions"><button class="button">Save threshold configuration</button></div></form>
<div class="alert info"><strong>Safety note:</strong> Changes take effect on the next request and are recorded as a medium-severity audit event.</div>
@endsection
