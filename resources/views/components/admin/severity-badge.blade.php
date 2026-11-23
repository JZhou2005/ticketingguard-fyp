@props(['level' => 'info', 'label' => null])
@php($tone = in_array(strtolower($level), ['critical', 'high', 'warning', 'medium', 'info', 'low', 'success'], true) ? strtolower($level) : 'info')
<span class="tg-admin-severity tg-admin-severity--{{ $tone }}">{{ $label ?? ucfirst($level) }}</span>
