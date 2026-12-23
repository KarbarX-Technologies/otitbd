@php
    $today_date = now(config('app.display_timezone'))->locale(app()->getLocale());
    $scene = App\Support\Scene::current();
@endphp
<x-layouts.app :title="__('home.title')" mood="full" :scene="$scene">
    {{-- Title and search --}}
    <section class="hero" data-p=".09">
        <h1>{{ __('home.title') }}</h1>
        <p class="mx-auto mt-3 max-w-155 text-balance text-ink">{{ __('home.intro') }}
            <a href="{{ route('memorials.create') }}" class="py-2.5 font-semibold whitespace-nowrap text-ink underline underline-offset-5">{{ __('home.hero_create') }}</a>
        </p>

        <div class="glass search-panel mt-5 text-left">
            <p class="flex flex-wrap items-center gap-x-2 px-3.5 pt-1 pb-2 text-label leading-normal text-muted">
                <x-icon name="pin" class="size-4" />
                <strong class="font-semibold text-ink">{{ __('home.scene_place') }}</strong>
                <span data-theme-words>{{ $scene->words() }}</span>
                @if ($scene->temperature !== null)
                    <span aria-hidden="true">·</span>
                    <span>{{ __("home.weather.{$scene->weather}") }}, @digits(__('home.temperature', ['degrees' => $scene->temperature]))</span>
                @endif
            </p>
            <livewire:search-form />
        </div>
        <p class="mt-2.5 text-label text-ink" aria-hidden="true">{{ __('search.area_hint') }}</p>
    </section>

    {{-- আজ স্মরণে: only public pages whose family agreed (enforced in HomeController's query) --}}
    <section aria-labelledby="today-heading" class="band">
        @if (count($today) === 1)
            @php($person = $today[0])
            <div class="glass lift relative flex flex-wrap items-center gap-x-14 gap-y-7 rounded-[36px] p-[clamp(22px,3.5vw,48px)]" data-rv="in">
                <x-scene.frame :person="$person" />
                <div class="min-w-0 flex-[1_1_260px]">
                    <p class="font-semibold text-sage"><time datetime="{{ $today_date->toDateString() }}">@digits($today_date->translatedFormat('j F'))</time> · {{ __('home.'.$person['anniversary'].'_anniversary') }}</p>
                    <h2 id="today-heading" class="kicker">{{ __('home.today_heading') }}</h2>
                    <h3 class="my-1.5 text-[clamp(28px,3.6vw,46px)] leading-[1.35]">
                        <a href="{{ route('memorials.show', $person['slug']) }}" class="text-ink after:absolute after:inset-0 after:rounded-[36px]">{{ $person['name'] }}</a>
                    </h3>
                    <x-scene.facts :person="$person" />
                    <p class="mt-5 border-t border-line pt-3.5 text-label text-muted">{{ __('home.today_consent') }}</p>
                </div>
            </div>
        @else
            <div class="glass rounded-[36px] p-[clamp(22px,3.5vw,48px)]" data-rv="in">
                <div class="text-center">
                    <p class="font-semibold text-sage"><time datetime="{{ $today_date->toDateString() }}">@digits($today_date->translatedFormat('j F'))</time></p>
                    <h2 id="today-heading" class="section-title">{{ __('home.today_heading') }}</h2>
                </div>
                @if ($today)
                    {{-- Several people: every frame the same size, so nobody comes before another. --}}
                    <ul class="mt-6 grid grid-cols-[repeat(auto-fit,minmax(min(230px,100%),1fr))] gap-x-6 gap-y-9">
                        @foreach ($today as $person)
                            <li class="flex">
                                <a href="{{ route('memorials.show', $person['slug']) }}" class="flex grow flex-col items-center text-center text-body">
                                    <x-scene.frame :person="$person" small />
                                    <span class="text-label font-semibold text-sage">{{ __('home.'.$person['anniversary'].'_anniversary') }}</span>
                                    <span class="font-serif text-[21px] leading-normal text-ink">{{ $person['name'] }}</span>
                                    <span class="text-meta leading-[1.6] text-muted"><x-scene.facts :person="$person" /></span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="mx-auto mt-5 max-w-130 text-center">
                        <p class="font-serif text-[19px] leading-[1.6] text-ink md:text-[22px]">{{ __('home.today_empty_title') }}</p>
                        <p class="mt-1.5 text-base leading-[1.7]">{{ __('home.today_empty_text') }}</p>
                    </div>
                @endif
                <p class="mt-7 border-t border-line pt-3.5 text-center text-label text-muted">{{ __('home.today_consent') }}</p>
            </div>
        @endif
    </section>

    {{-- Browse by village --}}
    <section aria-labelledby="villages-heading" class="band">
        <h2 id="villages-heading" class="section-title" data-rv="in">{{ __('home.villages_heading') }}</h2>
        <p class="mt-1.5 mb-6 max-w-150 text-pretty">{{ __('home.villages_text') }}</p>
        @if ($districts)
            <ul class="grid grid-cols-[repeat(auto-fit,minmax(min(220px,45%),1fr))] gap-3">
                @foreach ($districts as $district)
                    <li data-rv="in" style="animation-delay: {{ $loop->index * 0.07 }}s">
                        <a href="{{ route('search', ['district' => $district->id]) }}" class="glass lift flex min-h-16 items-center justify-between gap-2 rounded-[20px] px-5 font-medium text-ink">
                            {{ $district->name }}
                            <x-icon name="chevron-right" class="size-4.5 text-sage" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
        <a href="{{ route('districts.index') }}" class="mt-3 inline-flex min-h-11 items-center font-semibold underline underline-offset-5">@digits(__('home.all_districts', ['count' => 64]))</a>
    </section>

    {{-- বরেণ্য: only while the admin switch is on --}}
    @if ($notable)
        <section aria-labelledby="notable-heading" class="band">
            <div class="mb-5 flex items-baseline justify-between gap-3">
                <h2 id="notable-heading" class="section-title" data-rv="in">{{ __('notable.title') }}</h2>
                <a href="{{ route('notable.index') }}" class="inline-flex min-h-11 items-center font-semibold underline underline-offset-5">{{ __('notable.see_all') }}</a>
            </div>
            <ul class="grid grid-cols-[repeat(auto-fit,minmax(min(210px,45%),1fr))] gap-4">
                @foreach ($notable as $person)
                    <li class="flex" data-rv="in" style="animation-delay: {{ $loop->index * 0.11 }}s">
                        <a href="{{ route('memorials.show', $person['slug']) }}" class="glass lift medallion-card">
                            <span class="medallion" aria-hidden="true">
                                <canvas data-k="sprig" data-live></canvas>
                                @if ($person['photo'])
                                    <img src="{{ $person['photo'] }}" alt="" loading="lazy" decoding="async">
                                @else
                                    <span>{{ preg_match('/\X/u', $person['name'], $first) ? $first[0] : '' }}</span>
                                @endif
                            </span>
                            <span class="block font-serif text-[19px] leading-[1.45] text-ink">{{ $person['name'] }}</span>
                            <span class="mt-1 block text-label leading-[1.6] text-muted"><x-scene.facts :person="$person" /></span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Recently added --}}
    @if ($recent)
        <section aria-labelledby="recent-heading" class="band">
            <h2 id="recent-heading" class="mb-4 text-[26px]" data-rv="in">{{ __('home.recent_heading') }}</h2>
            <ul class="grid grid-cols-[repeat(auto-fit,minmax(min(280px,100%),1fr))] gap-4">
                @foreach ($recent as $person)
                    <li class="flex" data-rv="in">
                        <a href="{{ route('memorials.show', $person['slug']) }}" class="glass lift flex grow items-center gap-4 rounded-3xl px-6 py-5 text-ink">
                            @if ($person['photo'])
                                <x-portrait :src="$person['photo']" :alt="$person['name']" class="arch-photo w-14" />
                            @endif
                            <span class="min-w-0">
                                <span class="block font-serif text-[21px] leading-normal">{{ $person['name'] }}</span>
                                <span class="block text-meta leading-[1.6] text-muted"><x-scene.facts :person="$person" /></span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- How it works --}}
    <section aria-labelledby="how-heading" class="band">
        <h2 id="how-heading" class="section-title mb-9 text-center" data-rv="in">{{ __('home.how_heading') }}</h2>
        <ol class="grid grid-cols-[repeat(auto-fit,minmax(min(240px,100%),1fr))] gap-x-7 gap-y-9">
            @foreach ([1, 2, 3] as $step)
                <li class="text-center" data-rv="in" style="animation-delay: {{ $loop->index * 0.16 }}s">
                    <span aria-hidden="true" class="step-leaf">@digits($step)</span>
                    <h3 class="mt-4 mb-1 text-xl">{{ __("home.step_{$step}_title") }}</h3>
                    <p class="mx-auto max-w-68 text-balance">{{ __("home.step_{$step}_text") }}</p>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- Transparency --}}
    <section aria-labelledby="open-heading" class="band">
        <div class="glass flex flex-wrap items-center justify-between gap-x-10 gap-y-5 rounded-[32px] p-[clamp(24px,3.5vw,44px)]">
            <div class="min-w-0 flex-[1_1_320px]">
                <p class="font-semibold text-sage">{{ __('home.transparency_label') }}</p>
                <h2 id="open-heading" class="mt-0.5 mb-1.5 text-[clamp(24px,2.4vw,32px)]">{{ __('home.transparency_title') }}</h2>
                <p class="max-w-140 text-pretty">{{ __('home.transparency_text') }}</p>
            </div>
            <a href="{{ route('ledger') }}" class="inline-flex min-h-12 items-center rounded-full bg-sage-tint px-6 font-semibold">{{ __('home.ledger_link') }}</a>
        </div>
    </section>

    {{-- Closing call to action, by the water --}}
    <x-slot:shore>
        <section aria-labelledby="start-heading" class="relative px-5 pt-[clamp(100px,11vw,160px)] pb-37 text-center">
            <h2 id="start-heading" class="text-[clamp(30px,3.8vw,50px)] leading-[1.4] text-balance" data-rv="in">{{ __('home.cta_title') }}</h2>
            <p class="mt-2 mb-6 text-lg text-balance text-ink">{{ __('home.cta_text') }}</p>
            <a href="{{ route('memorials.create') }}" class="button-main lift">{{ __('home.cta_button') }}</a>
        </section>
    </x-slot:shore>
</x-layouts.app>
