{{-- One family on a phone: the parents next to the couple, the grandparents beyond them. --}}
@php
    $above = array_values(array_filter($half['above'], fn (array $above): bool => $above['parents'] !== []));
    $parts = $isBelow ? ['line', 'parents', 'grandparents'] : ['grandparents', 'parents', 'line'];
@endphp
@if ($half['parents'] !== [] || $half['missing'])
    @foreach ($parts as $part)
        @if ($part === 'line')
            <svg viewBox="0 0 100 24" preserveAspectRatio="none" aria-hidden="true" class="kin-lines block h-6 w-full"><path vector-effect="non-scaling-stroke" @class(['is-open', 'is-hot' => $half['of']->is($chosen) && $half['parents'] !== []]) @if ($half['parents'] === []) stroke-dasharray="3 6" @endif d="M50 0V24" /></svg>
        @elseif ($part === 'parents')
            <h2 class="mb-1 font-sans text-label font-semibold">{{ $bracket->label('bracket_parents', $half['of']) }}</h2>
            <div class="kin-couple">
                @forelse ($half['parents'] as $person)
                    <x-tree.person :tree="$tree" :words="$words" :person="$person" :to="$bracket->url($person)" :list="$bracket->list" />
                @empty
                    <x-tree.place :tree="$tree" :to="$half['of']" :as="$half['missing']" />
                @endforelse
            </div>
        @elseif ($above !== [])
            <div @class(['grid gap-2.5', 'grid-cols-2' => count($above) > 1, 'mt-3' => $isBelow, 'mb-3' => ! $isBelow])>
                @foreach ($above as $one)
                    <div class="min-w-0">
                        <h2 class="mb-1 font-sans text-label font-semibold">{{ $bracket->label('bracket_parents', $one['of']) }}</h2>
                        <div class="kin-couple is-stack">
                            @foreach ($one['parents'] as $person)
                                <x-tree.person :tree="$tree" :words="$words" :person="$person" :to="$bracket->url($person)" :list="$bracket->list" />
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    @endforeach
@endif
