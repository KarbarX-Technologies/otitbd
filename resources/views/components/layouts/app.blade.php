@props(['title' => null, 'noindex' => false, 'mood' => 'quiet', 'scene' => null, 'shore' => null])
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
    @if ($noindex)
        <meta name="robots" content="noindex">
    @endif
    <title>{{ $title ? $title.' · OtitBD' : 'OtitBD' }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">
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
