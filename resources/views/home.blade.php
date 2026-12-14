@php($today_date = now(config('app.display_timezone'))->locale(app()->getLocale()))
<x-layouts.app :title="__('home.title')">
    {{-- Hero and search --}}
    {{-- Sized by its content, as in the mockup: the search box lands a little above the middle
         (where the eye reads "centre") and the top of আজ স্মরণে shows on the first screen, so
         the page never looks as if it ends under the filters. --}}
    <section class="flex justify-center px-5 pt-7 pb-6 md:px-10 md:pt-12 md:pb-6">
        <div class="flex w-full max-w-190 min-w-0 flex-col gap-5.5 md:gap-7">
            <div class="flex flex-col gap-2.5 md:items-center md:gap-3.5 md:text-center">
                <x-branch class="h-12 w-24 md:h-15 md:w-30" />
                <h1 class="text-display md:text-display-lg">{{ __('home.title') }}</h1>
                <p class="md:text-xl">{{ __('home.intro') }}
                    <a href="{{ route('memorials.create') }}" class="inline-flex min-h-11 items-center font-medium whitespace-nowrap text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('home.hero_create') }}</a>
                </p>
            </div>

            <livewire:search-form />
        </div>
    </section>

    {{-- আজ স্মরণে: only public pages whose family agreed (enforced in the query once models exist) --}}
    <section aria-labelledby="today-heading" class="flex justify-center pt-11 pb-11 md:px-10 md:pt-14 md:pb-18">
        <div class="flex w-full max-w-280 min-w-0 flex-col gap-4 md:gap-7">
            <div class="flex flex-col gap-0.5 px-5 md:px-0">
                <p class="flex items-center gap-2 text-meta leading-[1.6] text-gold">
                    <x-icon name="leaf" class="size-4.5 text-gold-mid" />
                    <time datetime="{{ $today_date->toDateString() }}">@digits($today_date->translatedFormat('j F'))</time>
                </p>
                <h2 id="today-heading" class="text-2xl md:text-3xl">{{ __('home.today_heading') }}</h2>
            </div>

            @if ($today)
                <ul class="flex snap-x snap-proximity gap-3.5 overflow-x-auto px-5 pt-1 pb-3.5 md:grid md:grid-cols-[repeat(auto-fill,minmax(min(240px,100%),1fr))] md:gap-6 md:overflow-visible md:p-0">
                    @foreach ($today as $person)
                        <li class="w-55 shrink-0 snap-start md:w-auto">
                            <x-person-card :person="$person" variant="tile" :tone="$loop->index" />
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="mx-5 flex flex-col items-center gap-3.5 rounded-[20px] border border-dashed border-line-dashed bg-surface px-5 py-8 text-center md:mx-0 md:px-8 md:py-11">
                    <x-branch class="h-13.75 w-27.5" />
                    <p class="font-serif text-[19px] leading-[1.6] text-ink md:text-[22px]">{{ __('home.today_empty_title') }}</p>
                    <p class="max-w-130 text-base leading-[1.7]">{{ __('home.today_empty_text') }}</p>
                </div>
            @endif

            <p class="px-5 text-[15px] leading-[1.6] text-pretty text-muted md:px-0">{{ __('home.today_consent') }}</p>
        </div>
    </section>

    {{-- Browse by village --}}
    <section aria-labelledby="villages-heading" class="flex justify-center bg-sage-tint px-5 py-11 md:px-10 md:py-18">
        <div class="flex w-full max-w-280 min-w-0 flex-wrap items-start gap-4 md:gap-x-16 md:gap-y-6">
            <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-2">
                <h2 id="villages-heading" class="text-2xl md:text-3xl">{{ __('home.villages_heading') }}</h2>
                <p>{{ __('home.villages_text') }}</p>
            </div>

            <div class="flex min-w-0 flex-[2_1_480px] flex-col gap-2">
                @if ($districts)
                    <ul class="grid grid-cols-2 gap-2.5 md:grid-cols-[repeat(auto-fit,minmax(min(130px,100%),1fr))]">
                        @foreach ($districts as $district)
                            <li>
                                <a href="{{ route('search', ['district' => $district->id]) }}" class="flex min-h-12 items-center justify-between gap-2 rounded-field border border-line bg-surface pr-3.5 pl-4 text-ui text-body hover:border-sage-mid">
                                    {{ $district->name }}
                                    <x-icon name="chevron-right" class="size-4 text-muted" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <a href="{{ route('districts.index') }}" class="inline-flex min-h-11 items-center gap-2 self-start text-ui font-medium underline decoration-sage-mid underline-offset-[5px]">
                    @digits(__('home.all_districts', ['count' => 64]))
                    <x-icon name="arrow-right" class="size-4.5" />
                </a>
            </div>
        </div>
    </section>

    {{-- বরেণ্য: only while the admin switch is on --}}
    @if ($notable)
        <section aria-labelledby="notable-heading" class="flex justify-center px-5 py-11 md:px-10 md:py-18">
            <div class="flex w-full max-w-280 min-w-0 flex-col gap-2 md:gap-7">
                <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                    <h2 id="notable-heading" class="text-2xl md:text-3xl">{{ __('notable.title') }}</h2>
                    <a href="{{ route('notable.index') }}" class="inline-flex min-h-11 items-center gap-1.5 text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">
                        {{ __('notable.see_all') }}<x-icon name="arrow-right" class="size-4.5" />
                    </a>
                </div>
                <ul class="flex flex-col md:grid md:grid-cols-[repeat(auto-fit,minmax(min(320px,100%),1fr))] md:gap-6">
                    @foreach ($notable as $person)
                        <li>
                            <x-person-card :person="$person" :tone="$loop->index + 2" />
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- Recently added --}}
    @if ($recent)
        <section aria-labelledby="recent-heading" class="flex justify-center px-5 py-11 md:px-10 md:py-18">
            <div class="flex w-full max-w-280 min-w-0 flex-col gap-2 md:gap-7">
                <h2 id="recent-heading" class="text-2xl md:text-3xl">{{ __('home.recent_heading') }}</h2>
                <ul class="flex flex-col md:grid md:grid-cols-[repeat(auto-fill,minmax(min(320px,100%),1fr))] md:gap-6">
                    @foreach ($recent as $person)
                        <li>
                            <x-person-card :person="$person" :tone="$loop->index + 1" />
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- How it works --}}
    <section aria-labelledby="how-heading" class="flex justify-center bg-sage-tint px-5 py-11 md:px-10 md:py-18">
        <div class="flex w-full max-w-280 min-w-0 flex-col gap-6 md:gap-8">
            <h2 id="how-heading" class="text-2xl md:text-3xl">{{ __('home.how_heading') }}</h2>
            <ol class="grid gap-6 md:grid-cols-[repeat(auto-fit,minmax(min(300px,100%),1fr))] md:gap-x-10 md:gap-y-8">
                @foreach ([1, 2, 3] as $step)
                    <li class="flex items-start gap-4">
                        <span aria-hidden="true" class="inline-flex size-11 shrink-0 items-center justify-center rounded-full border border-sage-mid bg-bg font-serif text-xl leading-none text-sage">@digits($step)</span>
                        <div class="flex min-w-0 flex-col gap-1">
                            <h3 class="text-[19px] md:text-[21px]">{{ __("home.step_{$step}_title") }}</h3>
                            <p class="text-base leading-[1.7] md:text-md">{{ __("home.step_{$step}_text") }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- Transparency --}}
    <section class="flex justify-center px-5 pt-11 pb-11 md:px-10 md:pt-12 md:pb-18">
        <div class="flex w-full max-w-280 min-w-0 flex-wrap items-center justify-between gap-x-10 gap-y-3 rounded-panel border border-line bg-surface px-5 py-6 md:px-11 md:py-9">
            <div class="flex min-w-0 flex-[1_1_420px] flex-col gap-1.5">
                <p class="text-[15px] leading-[1.6] tracking-[0.04em] text-gold">{{ __('home.transparency_label') }}</p>
                <p class="font-serif text-xl leading-[1.6] text-ink md:text-2xl">{{ __('home.transparency_title') }}</p>
                <p class="text-base leading-[1.7] md:text-lg">{{ __('home.transparency_text') }}</p>
            </div>
            <a href="{{ route('ledger') }}" class="inline-flex min-h-11 items-center gap-2 self-start text-ui font-medium underline decoration-sage-mid underline-offset-[5px] md:self-center">
                {{ __('home.ledger_link') }}
                <x-icon name="arrow-right" class="size-4.5" />
            </a>
        </div>
    </section>

    {{-- Closing call to action --}}
    <section class="flex grow flex-col items-center justify-center gap-3.5 px-5 pt-12 pb-16 text-center md:px-10 md:pt-16 md:pb-24">
        <x-branch class="h-15 w-30" />
        <h2 class="text-2xl md:text-3xl">{{ __('home.cta_title') }}</h2>
        <p class="mb-2.5 max-w-130 leading-[1.7]">{{ __('home.cta_text') }}</p>
        <a href="{{ route('memorials.create') }}" class="inline-flex min-h-14 items-center justify-center rounded-button bg-sage px-6 text-lg font-medium text-surface-raised hover:bg-sage-dark">{{ __('home.cta_button') }}</a>
    </section>
</x-layouts.app>
