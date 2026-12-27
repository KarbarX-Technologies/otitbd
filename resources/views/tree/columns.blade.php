{{-- The computer's drawing: a column for each generation. It scrolls sideways in its own box when there are many. --}}
@php
    $top = 40;
@endphp
<p class="mb-3 min-h-7 text-ui"><span class="kin-gold">{{ __('tree.line') }}:</span> <span data-tree-steps>{{ implode(' › ', $words->steps($layout, $chosen)) }}</span></p>
<p id="tree-pan" class="mb-2 text-meta text-muted">{{ __('tree.explore') }} {{ __('tree.drag') }}</p>
<div aria-describedby="tree-pan" class="kin-columns" tabindex="0" role="region" aria-label="{{ $title }}" data-tree-columns data-tree-lit>
    <div class="relative" style="width: {{ $layout->width }}px; height: {{ $layout->height + $top }}px">
        <div class="kin-headings">
            @for ($generation = 0; $generation < $layout->generations; $generation++)
                @php
                    $all = $layout->ofGeneration($generation)->count();
                    $here = collect($layout->cards)->where('generation', $generation)->where('pointer', false)->sum(fn (array $card): int => count($card['people']));
                @endphp
                <p class="absolute top-0 leading-[1.6]" style="left: {{ $generation * $layout::COLUMN }}px; width: {{ $layout::CARD }}px">
                    <b class="font-semibold text-ink">{{ $words->generation($generation + 1) }}</b>
                    <span class="text-label text-muted">{{ $here === 0 ? __('tree.none_here') : ($here === $all ? $words->count('tree.people', $all) : __('tree.people_of', ['all' => $words->number($all), 'count' => $words->number($here)])) }}</span>
                </p>
            @endfor
        </div>
        <svg aria-hidden="true" width="{{ $layout->width }}" height="{{ $layout->height }}" class="kin-lines absolute left-0" style="top: {{ $top }}px">
            @foreach (collect($layout->lines)->sortBy('open') as $line)
                <path data-to="{{ $line['to']->slug }}" @class(['is-open' => $line['open']]) pathLength="1" d="{{ $line['path'] }}" />
            @endforeach
        </svg>
        @foreach ($layout->cards as $card)
            <div @class(['kin-card', 'is-below' => $card['generation'] > 1]) style="left: {{ $card['x'] }}px; top: {{ $card['y'] + $top }}px; width: {{ $layout::CARD }}px">
                @foreach ($card['people'] as $person)
                    @if ($card['pointer'])
                        <a href="{{ $layout->url($person) }}" data-tree-go class="kin-row"><x-tree.badge :words="$words" :person="$person" /><span class="kin-text"><span class="kin-name">{{ $words->name($person) }}</span><span class="kin-line">{{ __('tree.elsewhere') }}</span></span></a>
                    @else
                        <x-tree.row :words="$words" :layout="$layout" :person="$person" :href="$layout->url($person)" :chosen="$person->is($chosen)" title="{{ $words->name($person) }}" />
                    @endif
                @endforeach
            </div>
        @endforeach
    </div>
</div>
