@php
    $selected = $one->is($chosen);
    $hasChildren = $tree->childrenOf($one)->isNotEmpty();
@endphp
<a href="{{ $selected ? '#chosen-name' : $treeUrl($one) }}" @if ($selected) aria-current="true" @else data-tree-go @endif
    data-focus-person="{{ $one->slug }}" title="{{ $words->name($one) }}"
    @class(['kin-node-link', 'is-passed' => ! $words->isLiving($one)])>
    <x-tree.badge :words="$words" :person="$one" />
    <span class="kin-text">
        <span class="kin-name">{{ $words->name($one) }}</span>
        <span class="kin-line">{{ $words->role($one) }}</span>
    </span>
    @if (! $selected && $hasChildren && ($showCount ?? false))
        <span class="kin-node-count" title="{{ $words->childCount($one) }}"><span aria-hidden="true">+</span>{{ $words->number($tree->childrenOf($one)->count()) }}<span class="sr-only">{{ __('tree.children') }}</span></span>
    @endif
</a>
