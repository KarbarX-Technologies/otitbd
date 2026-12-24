{{-- The phone's drawing: the eldest couple, a tile for each child, and the open branch below. --}}
@php
    $across = min(4, max(1, count($layout->branches)));
    [$tile, $gap, $first] = [114, 10, 56];
    /* The drawing is 100 units wide whatever the screen; a gap between tiles is 2.8 of them. */
    $wide = (100 - 2.8 * ($across - 1)) / $across;
    $at = function (int $i) use ($across, $wide, $tile, $gap, $first): array {
        $column = $i % $across;
        $left = $column * ($wide + 2.8);

        return [round($left + $wide / 2, 2), round($column === $across - 1 ? $left - 1.4 : $left + $wide + 1.4, 2), $first + intdiv($i, $across) * ($tile + $gap)];
    };
    $bottom = $first + (int) ceil(count($layout->branches) / $across) * ($tile + $gap) - $gap;
@endphp
<div class="flex flex-col" data-tree-lit>
    <section aria-label="{{ __('tree.first_generation') }}" class="kin-couple">
        @foreach ([$layout->top, ...$layout->root['partners']] as $person)
            <x-tree.row :words="$words" :layout="$layout" :person="$person" :href="$layout->url($person)" :chosen="$person->is($chosen)" />
        @endforeach
    </section>
    @if ($layout->branches !== [])
        <section aria-labelledby="branches-heading" class="relative" style="height: {{ $bottom + 16 }}px">
            <h2 id="branches-heading" class="absolute top-4 left-1 font-sans text-label font-semibold">{{ $words->count($layout->root['partners'] === [] ? 'tree.own_children' : 'tree.their_children', count($layout->branches)) }}</h2>
            <svg aria-hidden="true" viewBox="0 0 100 {{ $bottom + 16 }}" preserveAspectRatio="none" class="kin-lines absolute inset-0 h-full w-full">
                @foreach ($layout->branches as $i => $branch)
                    @php([$middle, $gutter, $y] = $at($i))
                    <path data-to="{{ $branch['pointer'] ? '' : $branch['person']->slug }}" @class(['is-open' => $layout->isOpen($branch)]) pathLength="1" vector-effect="non-scaling-stroke"
                        d="M50 0V46H{{ $y === $first ? $middle : $gutter }}{{ $y === $first ? '' : 'V'.($y - 5).'H'.$middle }}V{{ $y }}" />
                    @if ($layout->isOpen($branch))
                        @php($end = $y + $tile)
                        <path data-below="{{ $branch['person']->slug }}" class="is-open" pathLength="1" vector-effect="non-scaling-stroke"
                            d="M{{ $middle }} {{ $end }}{{ $end === $bottom ? '' : 'V'.($end + 5).'H'.$gutter }}V{{ $bottom + 8 }}H9.4V{{ $bottom + 16 }}" />
                    @endif
                @endforeach
            </svg>
            <div class="kin-tiles" style="grid-template-columns: repeat({{ $across }}, minmax(0, 1fr))">
                @foreach ($layout->branches as $branch)
                    @php($person = $branch['person'])
                    <a href="{{ $layout->url($person, $branch['pointer']) }}" data-tree-go @if (! $branch['pointer']) data-p="{{ $person->slug }}" data-trail="{{ implode(' ', array_column($layout->trail($person), 'slug')) }}" @endif @if ($layout->isOpen($branch)) aria-current="true" @endif @class(['kin-tile', 'is-passed' => ! $words->isLiving($person)])>
                        <span aria-hidden="true" class="kin-badge">{{ $words->initial($person) }}</span>
                        <span class="kin-name">{{ $words->name($person) }}</span>
                        <span class="kin-line">{{ $branch['pointer'] ? '' : ($tree->you && $layout->peopleOf($branch)->contains('id', $tree->you->id) ? __('tree.your_branch') : ($words->childCount($person) ?: $words->count('tree.people', $layout->peopleOf($branch)->count()))) }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
    @if ($layout->open)
        @php($branch = $layout->open)
        <section aria-label="{{ __('tree.branch') }}" class="kin-open">
            <div class="kin-summary">
                <p class="font-semibold text-ink">{{ $words->names(collect([$branch['person'], ...$branch['partners']])) }}</p>
                <p class="text-label text-sage">{{ $words->branchCounts($branch['person'], $layout->peopleOf($branch)) }}</p>
                <p class="mt-1 text-label"><b class="kin-gold font-semibold">{{ $words->isYou($chosen) ? __('kinship.you') : $words->name($chosen) }}:</b> {{ $words->about($chosen, few: true) ?: __('tree.nothing_more') }}</p>
            </div>
            <ul class="kin-list is-first">
                @include('tree.rows', ['block' => $branch])
            </ul>
        </section>
    @endif
</div>
