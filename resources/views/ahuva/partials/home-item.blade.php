@php
    $span = (int) ($item['span'] ?? 12);
    // share of the page width, for the 6-column tablet layout
    $frac = $parentFrac * min($span, $parentCols) / $parentCols;
    $span6 = max(2, min(6, (int) round($frac * 6)));
    // small number cards side by side: the longest word in their titles decides how narrow a card may get
    $tileWord = empty($item['columns']) ? 0 : collect($item['items'])
        ->flatMap(fn ($child) => preg_split('/\s+/u', __('ahuva.home.titles.' . ($child['title'] ?? ''))))
        ->max(fn ($word) => mb_strlen($word));
@endphp
@if(! empty($item['group']))
    <div class="ah-group{{ ! empty($item['title']) ? ' ah-card' : '' }}" style="--span: {{ $span }}; --s6: {{ $span6 }}; --cols: {{ (int) ($item['columns'] ?? $span) }}" data-group="{{ $id }}" @if(! empty($item['tabs'])) data-tabs="1" @endif>
        @if(! empty($item['title']))
            <header class="ah-card-head"><h2 class="aw-title">{{ __('ahuva.home.titles.' . $item['title']) }}</h2></header>
        @endif
        <div class="ah-grid{{ $tileWord ? ' ah-tiles' : '' }}" style="--cols: {{ (int) ($item['columns'] ?? $span) }}@if($tileWord); --tile-word: {{ $tileWord }}@endif">
            @foreach($item['items'] as $j => $child)
                @include('ahuva.partials.home-item', ['item' => $child, 'id' => $id . '-' . $j, 'parentCols' => (int) ($item['columns'] ?? $span), 'parentFrac' => $frac])
            @endforeach
        </div>
    </div>
@else
    <section class="aw{{ ! empty($item['tall']) ? ' aw-tall' : '' }}{{ ! empty($item['float']) ? ' aw-float' : '' }}{{ ! empty($item['fixed']) ? ' aw-fixed' : '' }}"
             id="aw-{{ $id }}" data-id="{{ $id }}" data-w="{{ $item['w'] }}" data-set="{{ $item['set'] ?? '' }}"
             data-opt="{{ json_encode($item['opt'] ?? new stdClass()) }}" style="--span: {{ $span }}; --s6: {{ $span6 }}" aria-labelledby="aw-{{ $id }}-title"
             @if(! empty($item['items'])) data-items="{{ json_encode($item['items']) }}" @endif>
        <header class="aw-head">
            <h2 class="aw-title" id="aw-{{ $id }}-title">{{ __('ahuva.home.titles.' . $item['title']) }}</h2>
            <span class="aw-stale" hidden></span>
        </header>
        <div class="aw-body"><p class="aw-msg aw-loading">{{ __('ahuva.home.state.loading') }}</p></div>
    </section>
@endif
