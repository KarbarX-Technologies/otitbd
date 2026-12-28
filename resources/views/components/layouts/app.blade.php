@props(['title' => null, 'noindex' => false, 'mood' => 'quiet', 'scene' => null, 'shore' => null, 'memorial' => null, 'portrait' => null])
{{--
    mood: how much of the scene stands behind the page.
      full: the home page. quiet: pages to read. calm: a memorial. still: forms, nothing moves. off: the admin panel.
    scene: the sky right now (App\Support\Scene). shore: what stands by the water, above the footer.
--}}
@php($scene = $mood === 'off' ? null : $scene ?? App\Support\Scene::current())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if ($noindex || ! App\Support\PublicPages::indexable(request()->route()?->getName(), $memorial))
        <meta name="robots" content="noindex">
        <title>{{ $title ? $title.' · OtitBD' : 'OtitBD' }}</title>
    @else
        @include('components.layouts.metadata')
    @endif
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="manifest" href="/manifest.json">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="theme-color" content="{{ $scene?->skyColour() ?? '#f7f3ea' }}">
    @fonts(['noto-sans-bengali', $scene ? 'noto-serif-bengali-scene' : 'noto-serif-bengali'])
    @vite(['resources/css/app.css', 'resources/js/app.js', ...($scene ? ['resources/css/scene.css', 'resources/js/scene.js'] : [])])
</head>
<body @class(['flex min-h-screen flex-col', 'scene' => $scene])
    @if ($scene) data-mood="{{ $mood }}" data-theme="{{ $scene->theme }}" data-weather="{{ $scene->weather }}" data-wind="{{ $scene->wind }}" data-moon="{{ round($scene->moon, 4) }}" data-changes="{{ json_encode($scene->changes()) }}" @endif>
    @if ($scene)
        <x-scene.sky :scene="$scene" :full="$mood === 'full'" />
    @endif

    <x-site-header />

    <aside hidden data-install-banner aria-label="{{ __('site.install') }}" class="relative z-10 mx-auto mt-3 w-full max-w-lg px-4">
        <div class="flex items-center gap-2 rounded-panel border border-line bg-surface-raised py-2 pr-1 pl-3 shadow-card">
            <img src="/android-chrome-192x192.png" loading="lazy" width="36" height="36" alt="" class="size-9 shrink-0 rounded-lg">
            <p class="grow text-meta leading-snug text-ink">{{ __('site.install_hint') }}</p>
            <button type="button" data-install class="min-h-11 shrink-0 rounded-full bg-sage px-3 text-meta font-semibold text-surface-raised">{{ __('site.install_action') }}</button>
            <button type="button" data-install-dismiss aria-label="{{ __('site.install_later') }}" class="size-11 shrink-0 rounded-full text-2xl text-muted">×</button>
        </div>
    </aside>

    <main class="flex grow flex-col">
        {{ $slot }}
    </main>

    @if ($scene)
        <div class="shore">
            <x-scene.water :full="$mood === 'full'" />
            {{ $shore }}
            <x-site-footer weather-credit />
        </div>
    @else
        <x-site-footer />
    @endif
</body>
</html>
