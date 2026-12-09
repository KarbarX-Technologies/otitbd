@php
    $count = $results->total();
    $hasArea = $district !== null;
@endphp
<x-layouts.app :title="$text !== '' ? $text : __('search.page_title')" noindex>
    <section class="flex justify-center px-5 pt-3 pb-12 md:px-10 md:pt-6 md:pb-18">
        <div class="flex w-full max-w-280 min-w-0 flex-col gap-7 md:grid md:grid-cols-[300px_minmax(0,1fr)] md:items-start md:gap-x-12 md:gap-y-8">
            <livewire:search-form layout="results" :query="$text" :district="$district?->id" :upazila="$upazila?->id" :union="$union?->id" :village="$village" />

            <div class="flex min-w-0 flex-col gap-2.5 md:col-start-2 md:row-start-2">
                @if (! $asked)
                    <div class="flex flex-col items-center gap-3.5 px-2 pt-5 pb-2 text-center md:px-6 md:pt-8">
                        <x-branch class="h-15 w-30" />
                        <h1 class="font-serif text-[23px] leading-[1.55] text-ink md:text-3xl">{{ __('search.ask_title') }}</h1>
                        <p class="max-w-130 md:text-lg">{{ __('search.ask_text') }}</p>
                    </div>
                @elseif ($count === 0)
                    <div class="flex flex-col items-center gap-3.5 px-2 pt-5 pb-2 text-center md:px-6 md:pt-8">
                        <x-branch class="h-15 w-30" />
                        <h1 class="font-serif text-[23px] leading-[1.55] text-ink md:text-3xl">{{ __($text === '' ? 'search.none_title_area' : 'search.none_title') }}</h1>
                        <p class="mb-2.5 max-w-130 md:text-lg">
                            @if ($text === '')
                                {{ __('search.none_text_area', ['place' => $place]) }}
                            @else
                                {{ __($hasArea ? 'search.none_text_place' : 'search.none_text', ['q' => $text, 'place' => $place]) }}
                            @endif
                        </p>
                        <a href="{{ route('memorials.create') }}"
                            class="inline-flex min-h-14 items-center justify-center rounded-button bg-sage px-6 text-lg font-medium text-surface-raised hover:bg-sage-dark md:px-9 md:text-[19px]">{{ __('search.create') }}</a>
                        @if ($hasArea && $text !== '')
                            <a href="{{ route('search', ['q' => $text]) }}"
                                class="inline-flex min-h-11 items-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('search.without_area') }}</a>
                        @endif
                    </div>
                @else
                    <div class="flex flex-col gap-1">
                        <h1 class="font-serif text-[21px] leading-[1.55] text-ink md:text-[26px]">
                            @digits($text === ''
                                ? trans_choice('search.results_title_area', $count)
                                : trans_choice('search.results_title', $count, ['q' => $text]))
                        </h1>
                        <p class="text-base leading-[1.7] md:text-md">{{ __('search.results_hint') }}</p>
                    </div>

                    <ul aria-label="{{ __('search.results_label') }}" class="mt-2 flex flex-col gap-3.5 md:gap-4">
                        @foreach ($results as $memorial)
                            <li><x-memorial-result :memorial="$memorial" :tone="$loop->index" /></li>
                        @endforeach
                    </ul>

                    @if ($results->hasPages())
                        <nav aria-label="{{ __('search.pages') }}" class="mt-3 flex items-center justify-between gap-3">
                            @if ($results->onFirstPage())
                                <span></span>
                            @else
                                <a href="{{ $results->previousPageUrl() }}" rel="prev" class="inline-flex min-h-11 items-center rounded-button border border-sage-mid px-4 text-ui font-medium text-sage hover:bg-sage-tint">{{ __('search.previous') }}</a>
                            @endif
                            <span class="text-meta text-muted">@digits(__('search.page_of', ['page' => $results->currentPage(), 'last' => $results->lastPage()]))</span>
                            @if ($results->hasMorePages())
                                <a href="{{ $results->nextPageUrl() }}" rel="next" class="inline-flex min-h-11 items-center rounded-button border border-sage-mid px-4 text-ui font-medium text-sage hover:bg-sage-tint">{{ __('search.next') }}</a>
                            @else
                                <span></span>
                            @endif
                        </nav>
                    @endif

                    <div class="mt-3 flex flex-wrap items-center justify-between gap-x-8 gap-y-3 rounded-card border border-dashed border-line-dashed p-5">
                        <p class="flex-[1_1_260px] text-base leading-[1.7]">{{ __('search.not_here') }}</p>
                        <a href="{{ route('memorials.create') }}"
                            class="inline-flex min-h-12 items-center justify-center rounded-[14px] border border-sage-mid px-5 text-ui font-medium text-sage hover:bg-sage-tint">{{ __('search.create') }}</a>
                    </div>
                @endif
            </div>
        </div>
    </section>
</x-layouts.app>
