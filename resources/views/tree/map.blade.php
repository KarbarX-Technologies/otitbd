@php
    $path = $tree->you ? array_flip(array_column($tree->kinship($tree->you)->way($chosen), 'id')) : [];
@endphp
<div class="kin-map" data-map data-collapse="{{ __('tree.collapse') }}" data-expand="{{ __('tree.expand') }}" data-count="{{ __('tree.viewing', ['count' => '#']) }}">
    <div class="kin-map-tools">
        <strong>{{ __($descendants ? 'tree.descendants' : 'tree.overview') }} · <span data-map-count></span></strong>
        <button type="button" data-map-reset hidden>{{ __('tree.expand_all') }}</button>
        <div class="ml-auto flex items-center">
            <button type="button" data-zoom="out" aria-label="{{ __('tree.zoom_out') }}">−</button>
            <button type="button" data-zoom="actual" dir="ltr">100%</button>
            <button type="button" data-zoom="in" aria-label="{{ __('tree.zoom_in') }}">+</button>
            <button type="button" data-zoom="fit">{{ __('tree.fit') }}</button>
        </div>
    </div>
    <div class="kin-viewport" tabindex="0" role="region" aria-label="{{ __('tree.map') }}" data-viewport>
        <div data-world>
            <svg class="kin-links" aria-hidden="true"></svg>
            @foreach ($tree->people as $one)
                <div class="kin-map-node" data-node="{{ $one->slug }}" data-parents="{{ $tree->parentsOf($one)->pluck('slug')->implode(' ') }}"
                    data-spouses="{{ $tree->spousesOf($one)->pluck('slug')->implode(' ') }}" data-path="{{ $path[$one->id] ?? '' }}">
                    <a href="{{ $treeUrl($one) }}" data-tree-go @if ($chosen->is($one)) aria-current="true" @endif
                        @class(['kin-node-link', 'is-passed' => ! $words->isLiving($one)]) title="{{ $words->name($one) }}">
                        <x-tree.badge :words="$words" :person="$one" />
                        <span class="kin-text">
                            <span class="kin-name">{{ $words->name($one) }}</span>
                            <span class="kin-line">{{ $words->role($one) }}</span>
                        </span>
                    </a>
                </div>
            @endforeach
        </div>
    </div>
    <svg data-minimap preserveAspectRatio="none" role="img" aria-label="{{ __('tree.map') }}"></svg>
    <p class="text-meta text-muted">{{ __('tree.pan_hint') }}</p>
    <noscript><a href="{{ $treeUrl($chosen) }}">{{ __('tree.focus') }}</a></noscript>
</div>
