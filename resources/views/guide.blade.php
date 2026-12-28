@php
    $title = __("guides.$feature.title");
    $destination = match ($feature) {
        'memorials' => 'memorials.create',
        'tree' => 'my.family',
        'guests' => 'occasions.index',
    };
@endphp
<x-layouts.app :title="$title">
    <div class="mx-auto w-full max-w-3xl px-4 pt-9 pb-16 md:pt-16">
        <article class="glass rounded-[32px] px-5 py-7 md:p-11">
            <header class="guide-lead">
                <span aria-hidden="true" class="family-art art-{{ $feature }}"></span>
                <div>
                    <h1 class="section-title">{{ $title }}</h1>
                    <p class="mt-2 text-lg leading-relaxed">{{ __("guides.$feature.intro") }}</p>
                </div>
            </header>
            <h2 class="mt-6 border-t border-line pt-6 text-2xl">{{ __('guides.how') }}</h2>
            <ol class="mt-4 flex flex-col gap-4">
                @foreach (__("guides.$feature.steps") as $step)
                    <li class="flex items-start gap-3 leading-relaxed">
                        <span aria-hidden="true" class="inline-grid size-8 shrink-0 place-items-center rounded-full bg-sage-tint font-semibold text-sage">@digits($loop->iteration)</span>
                        <span>{{ $step }}</span>
                    </li>
                @endforeach
            </ol>
            <div class="mt-7 text-center">
                <a class="button-main lift gap-3" href="{{ route($destination) }}">{{ __("guides.$feature.action") }} <x-icon name="arrow-right" class="size-5" /></a>
                @guest
                    <p class="mt-3 text-meta text-muted">{{ __('guides.sign_in') }}</p>
                @endguest
            </div>
        </article>
        @if (config('features.family_tree'))
            <nav aria-label="{{ __('guides.other') }}" class="mt-5 flex flex-wrap justify-center gap-x-7">
                @foreach (['memorials', 'tree', 'guests'] as $other)
                    @if ($feature !== $other)
                        <a class="inline-flex min-h-11 items-center font-medium text-sage underline underline-offset-4" href="{{ route('guide.'.$other) }}">{{ __("guides.$other.title") }}</a>
                    @endif
                @endforeach
            </nav>
        @endif
    </div>
</x-layouts.app>
