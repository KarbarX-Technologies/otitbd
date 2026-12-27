@php
    $siblings = $tree->siblingsOf($chosen);
    $partners = $tree->spousesOf($chosen);
    $grandparents = $parents->flatMap($tree->parentsOf(...))->unique('id')->reject(fn ($one) => $one->is($chosen));
    $grandchildren = $children->flatMap($tree->childrenOf(...))->unique('id')->reject(fn ($one) => $one->is($chosen));
@endphp
<div class="kin-focus" data-focus>
    <svg class="kin-links" aria-hidden="true"></svg>
    @foreach (['grandparents' => $grandparents, 'parents_group' => $parents] as $group => $people)
        @if ($people->isNotEmpty())
            <div class="kin-band" data-band="{{ $group }}">
                <p>{{ __('tree.'.$group) }}</p>
                <div class="kin-rank">
                    @foreach ($people as $one)
                        <div data-children="{{ $tree->childrenOf($one)->pluck('slug')->implode(' ') }}">
                            @include('tree.focus-person')
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endforeach
    <div class="kin-middle">
        @foreach (['siblings' => $siblings, 'current_person' => collect([$chosen]), 'spouse_group' => $partners] as $group => $people)
            <div class="kin-band" data-band="{{ $group }}">
                @if ($people->isNotEmpty())
                    <p>{{ __('tree.'.$group) }}</p>
                    <div class="kin-rank">
                        @foreach ($people as $one)
                            <div @if ($one->is($chosen)) data-children="{{ $children->pluck('slug')->implode(' ') }}" @endif>
                                @include('tree.focus-person', ['showCount' => true])
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>
    @foreach (['children' => $children, 'grandchildren' => $grandchildren] as $group => $people)
        @if ($people->isNotEmpty())
            <div class="kin-band" data-band="{{ $group }}">
                <p>{{ __('tree.'.$group) }} · {{ $words->number($people->count()) }}</p>
                <div class="kin-rank">
                    @foreach ($people as $one)
                        <div data-children="{{ $tree->childrenOf($one)->pluck('slug')->implode(' ') }}">
                            @include('tree.focus-person', ['showCount' => true])
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endforeach
    <template data-scroll-buttons>
        @foreach (['prev_group', 'next_group'] as $key)
            <button type="button" aria-label="{{ __('tree.'.$key) }}" class="kin-skip"><x-icon name="chevron-right" class="size-4" /></button>
        @endforeach
    </template>
</div>
