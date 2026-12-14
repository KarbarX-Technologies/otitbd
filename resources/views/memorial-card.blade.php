<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('card.title', ['name' => $memorial->name]) }} · OtitBD</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>@page { margin: 12mm; }</style>
</head>
<body class="flex min-h-screen flex-col items-center gap-6 px-5 py-8 print:block print:bg-white print:p-0">
    {{-- Printed as it looks: one card, about 10 cm wide, to cut out and keep or frame. --}}
    <article class="flex w-full max-w-[10cm] flex-col items-center gap-3 rounded-card border border-line bg-surface-raised px-7 pt-7 pb-6 text-center print:mx-auto print:break-inside-avoid print:border-ink/40 print:bg-white">
        <p class="text-label tracking-[0.06em] text-muted">{{ __('card.in_memory') }}</p>
        <h1 class="font-serif text-display leading-snug font-medium text-ink">{{ $memorial->name }}</h1>
        <x-life-years :memorial="$memorial" class="font-serif text-[21px] leading-normal tracking-[0.03em] text-gold" />
        <div class="mt-2 w-[4.5cm] bg-white p-1 [&>svg]:block [&>svg]:size-full" role="img" aria-label="{{ __('card.qr_label') }}">{!! $qrSvg !!}</div>
        <p class="max-w-[22ch] text-meta leading-[1.6] text-body">{{ __('card.scan') }}</p>
        <p class="mt-1 flex items-center gap-1.5 text-label text-muted">
            <x-logo class="h-4.5 w-4" />otitbd.com
        </p>
    </article>

    <div class="flex flex-wrap items-center justify-center gap-3 print:hidden">
        <button type="button" onclick="window.print()"
            class="inline-flex min-h-12 items-center justify-center rounded-button bg-sage px-6 text-ui font-medium text-white hover:bg-sage-dark">{{ __('card.print') }}</button>
        <a href="{{ $pageUrl }}"
            class="inline-flex min-h-12 items-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('card.back') }}</a>
    </div>
    <p class="max-w-[38ch] text-center text-[15px] leading-[1.6] text-muted print:hidden">{{ __($memorial->visibility === \App\Enums\Visibility::Link ? 'card.hint_link' : 'card.hint') }}</p>
</body>
</html>
