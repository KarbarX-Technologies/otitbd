{{-- One card on a phone and, folded under it, the children. "runsOn": the gold line goes on to someone further down. --}}
@php
    $person = $block['person'];
    $folds = $layout->folds($block);
    $partner = count($block['partners']) === 1 ? $block['partners'][0] : null;
    $isMany = count($block['partners']) > 1;
    $isMarried = fn ($one) => $tree->areSpouses($person, $one);
@endphp
<li @class(['kin-node', 'is-own' => $layout->isOwnLine($person), 'is-before-own' => $runsOn, 'is-level' => $block['generation'] > 5])>
    <div role="group" aria-label="{{ $partner && $isMarried($partner) ? __('tree.couple').': ' : '' }}{{ $words->names(collect([$person, ...$block['partners']])) }}"
        @class(['kin-unit', 'is-couple' => $partner, 'is-many' => $isMany])>
        <x-tree.half :words="$words" :layout="$layout" :person="$person" :chosen="$person->is($chosen)" />
        @if ($partner)
            <x-tree.half :words="$words" :layout="$layout" :person="$partner" :chosen="$partner->is($chosen)" />
            @if ($isMarried($partner))
                <span class="kin-rings"><x-tree.rings /></span>
            @endif
        @endif
    </div>
    @foreach ($folds as $fold)
        @if ($isMany && $fold['partner'])
            <div class="kin-unit is-many is-next">
                <x-tree.half :words="$words" :layout="$layout" :person="$fold['partner']" :chosen="$fold['partner']->is($chosen)" />
                @if ($isMarried($fold['partner']))
                    <span class="kin-rings"><x-tree.rings /></span>
                @endif
            </div>
        @endif
        @if ($fold['count'] > 0)
            @php($all = [...$fold['couples'], ...$fold['singles']])
            @php($lastOwn = collect($all)->keys()->last(fn (int $i): bool => $layout->isOwnLine($all[$i]['person']) && ! $all[$i]['pointer']) ?? -1)
            <details data-fold="{{ $fold['key'] }}" @if ($fold['open']) open @endif @class(['kin-fold', 'is-many' => $isMany, 'is-final' => $loop->last])>
                <summary>
                    <span class="sr-only">{{ $words->names(collect(array_filter([$person, $fold['partner']]))) }}:</span>
                    <span>{{ __('tree.fold', ['children' => $words->count('tree.children_count', $fold['count']), 'generation' => $words->generation($block['generation'] + 2)]) }}</span>
                    <svg aria-hidden="true" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6.5l5 5 5-5" /></svg>
                </summary>
                <ul>
                    @foreach ($fold['couples'] as $i => $child)
                        @include('tree.rows', ['block' => $child, 'runsOn' => $i < $lastOwn])
                    @endforeach
                    @if ($fold['singles'] !== [])
                        <li @class(['kin-node', 'is-own' => $lastOwn >= count($fold['couples']), 'is-level' => $block['generation'] > 4])>
                            <ul class="kin-few">
                                @foreach ($fold['singles'] as $child)
                                    <li @class(['kin-unit', 'is-own' => ! $child['pointer'] && $layout->isOwnLine($child['person'])])>
                                        <x-tree.half :words="$words" :layout="$layout" :person="$child['person']" :chosen="! $child['pointer'] && $child['person']->is($chosen)" :elsewhere="$child['pointer']" />
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @endif
                </ul>
            </details>
        @endif
    @endforeach
</li>
