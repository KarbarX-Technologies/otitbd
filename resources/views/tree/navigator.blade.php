<div class="kin-navigator">
    <button type="button" hidden data-tree-back class="size-11 shrink-0 cursor-pointer rounded-full text-sage hover:bg-sage-tint" aria-label="{{ __('tree.previous') }}" title="{{ __('tree.previous') }}">
        <x-icon name="arrow-right" class="mx-auto size-5 rotate-180" />
    </button>
    <nav class="kin-modes" aria-label="{{ __('tree.views') }}">
        @foreach (['focus' => 'focus', 'whole' => 'overview'] as $mode => $key)
            <a href="{{ $treeUrl($chosen, $mode) }}" data-tree-go @if (($overview && ! $descendants && $mode === 'whole') || (! $overview && $mode === 'focus')) aria-current="page" @endif>{{ __('tree.'.$key) }}</a>
        @endforeach
    </nav>
    <button type="button" data-tree-center class="size-11 shrink-0 cursor-pointer rounded-full text-sage hover:bg-sage-tint" title="{{ __('tree.center') }}" aria-label="{{ __('tree.center') }}">
        <x-icon name="locate" class="mx-auto size-5" />
    </button>
    <details data-generations>
        <summary class="flex min-h-12 cursor-pointer list-none items-center justify-center gap-1 rounded-field px-2 text-ui font-medium text-sage hover:bg-sage-tint">
            <span class="max-lg:sr-only">{{ __('tree.browse') }}</span>
            <svg aria-hidden="true" class="size-5 lg:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="m2 7 10-5 10 5-10 5zM2 12l10 5 10-5M2 17l10 5 10-5"/></svg>
            <x-icon name="chevron-down" class="size-4 max-lg:hidden" />
        </summary>
        <div class="kin-directory">
            @for ($i = 0; $i <= $layout->generations; $i++)
                @php
                    $other = $i === $layout->generations;
                    $generation = $other ? $tree->people->diffKeys($layout->people()) : $layout->ofGeneration($i);
                @endphp
                @continue($generation->isEmpty())
                <details name="generation" class="border-b border-line last:border-0">
                    <summary class="min-h-12 cursor-pointer px-3 py-3 font-medium text-ink">
                        {{ $other ? __('tree.other_branches') : $words->generation($i + 1) }}
                        <span class="float-right text-meta text-muted">{{ $words->count('tree.people', $generation->count()) }}</span>
                    </summary>
                    @foreach ($generation as $person)
                        <a href="{{ $other ? $treeUrl($person) : $layout->url($person) }}" data-tree-go data-directory-person="{{ $person->slug }}" @if ($chosen->is($person)) aria-current="true" @endif
                            class="flex min-h-12 flex-wrap items-center justify-between gap-x-2 rounded-field px-3 py-2 text-ui wrap-anywhere hover:bg-sage-tint aria-current:bg-sage-tint" title="{{ $words->name($person) }}">
                            <span>{{ $words->name($person) }}</span>
                            <span class="text-meta text-muted">{{ $words->line($person) }}</span>
                        </a>
                    @endforeach
                </details>
            @endfor
        </div>
    </details>
    @include('tree.search-menu')
    <div class="ml-auto hidden gap-3 lg:flex">@include('tree.buttons')</div>
</div>
