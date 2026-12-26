@props(['state' => 'unknown', 'label' => null])
@php
    $state = in_array($state, ['down', 'crit', 'major', 'warn', 'info', 'maint', 'unknown', 'paused', 'ok'], true) ? $state : 'unknown';
    $label ??= __('ahuva.appearance.states.' . $state);
@endphp
<span {{ $attributes->class(['an-state', 'an-state-' . $state]) }}><svg aria-hidden="true" focusable="false"><use href="#s-{{ $state }}"/></svg><span class="an-state-word">{{ $label }}</span></span>
