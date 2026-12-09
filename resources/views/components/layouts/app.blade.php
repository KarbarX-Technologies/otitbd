@props(['title' => null, 'noindex' => false])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if ($noindex)
        <meta name="robots" content="noindex">
    @endif
    <title>{{ $title ? $title.' · OtitBD' : 'OtitBD' }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col">
    <x-site-header />

    <main class="flex grow flex-col">
        {{ $slot }}
    </main>

    <x-site-footer />
</body>
</html>
