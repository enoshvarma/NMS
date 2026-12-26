@props(['name' => 'device', 'state' => null, 'label' => null, 'kind' => 'object'])
@php
    // kind: object (devices and things, can carry a state) or tool (menus and tools)
    $meaning = \App\Services\Ahuva\Appearance\Icons::has($name) ? $name : \App\Services\Ahuva\Appearance\Icons::forType($name);
    [$line, $solid] = \App\Services\Ahuva\Appearance\Icons::pair($meaning);
    $state = in_array($state, ['ok', 'down', 'crit', 'major', 'warn', 'info', 'maint', 'unknown', 'paused'], true) ? $state : null;
@endphp
<i {{ $attributes->class(['ai', 'ai-' . ($kind === 'tool' ? 'tool' : 'object')]) }} data-ai="{{ $meaning }}" @if($state) data-state="{{ $state }}" @endif @if($label) role="img" aria-label="{{ $label }}" @else aria-hidden="true" @endif><svg class="ai-line" focusable="false" aria-hidden="true"><use href="{{ asset('images/ahuva/icons.svg') }}#{{ $line }}"/></svg><span class="ai-solid fa-solid {{ $solid }}" aria-hidden="true"></span>@if($state)<svg class="ai-badge" focusable="false" aria-hidden="true"><use href="#s-{{ $state }}"/></svg>@endif</i>
