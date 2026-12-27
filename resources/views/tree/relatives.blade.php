@php
    $groups = [
        'children' => $tree->childrenOf($chosen),
        'parents_group' => $tree->parentsOf($chosen),
        'spouse_group' => $tree->spousesOf($chosen),
        'siblings' => $tree->siblingsOf($chosen),
    ];
    $relativeUrl = fn ($one) => $layout->has($one) ? $layout->url($one) : $tree->url('memorials.family.tree', ['person' => $one->slug]);
@endphp
@if ($tree->you && ! $words->isYou($chosen))
    <details data-relationship>
        <summary class="min-h-11 cursor-pointer py-2.5 text-ui font-medium text-sage">{{ __('find.way') }}</summary>
        <ol class="border-l-2 border-line pl-3">
            @foreach ($tree->kinship($tree->you)->way($chosen) as $step)
                @php($one = $tree->people->get($step['id']))
                <li>
                    <a href="{{ $relativeUrl($one) }}" data-tree-go @if ($loop->last) aria-current="true" @endif class="flex min-h-11 flex-col justify-center py-1 text-ui wrap-anywhere hover:underline">
                        <span class="font-medium">{{ $words->name($one) }}</span>
                        <span class="text-meta text-muted">{{ $words->label($one) }}</span>
                    </a>
                </li>
            @endforeach
        </ol>
    </details>
@elseif (! $tree->you && $tree->isFamily())
    <details>
        <summary class="min-h-11 cursor-pointer py-2.5 text-ui font-medium text-sage">{{ __('find.way') }}</summary>
        <p class="text-meta leading-relaxed">{{ __('find.who_are_you') }}</p>
        @can('claim', $chosen)
            <a href="{{ route('people.show', $chosen) }}#claim" class="inline-flex min-h-11 items-center text-ui text-sage underline underline-offset-4">{{ __('tree.claim') }}</a>
        @endcan
    </details>
@endif
@if ($children->isNotEmpty() && ! $descendants)
    <a href="{{ $treeUrl($chosen, 'descendants') }}" data-tree-go class="kin-descendants">{{ __('tree.see_descendants') }} <x-icon name="arrow-right" class="size-4" /></a>
@endif
<div data-relatives class="flex flex-col gap-3">
    @foreach ($groups as $key => $people)
        @if ($people->isNotEmpty())
            <div data-relatives-group="{{ $key }}">
                <h3 class="kin-gold text-meta font-semibold">{{ __('tree.'.$key) }} · {{ $words->number($people->count()) }}</h3>
                @foreach ($people as $one)
                    <a href="{{ $relativeUrl($one) }}" data-tree-go @class(['kin-row', 'is-passed' => ! $words->isLiving($one)])>
                        <x-tree.badge :words="$words" :person="$one" />
                        <span class="kin-text">
                            <span class="kin-name">{{ $words->name($one) }}</span>
                            <span class="kin-line">{{ $words->role($one) }}</span>
                        </span>
                        <x-icon name="chevron-right" class="ml-auto size-4 self-center text-sage" />
                    </a>
                @endforeach
            </div>
        @endif
    @endforeach
</div>
