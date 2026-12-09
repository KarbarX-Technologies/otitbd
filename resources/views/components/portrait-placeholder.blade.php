@props(['tone' => 0])
@php
    /* Placeholder photo tones from the mockup: [background, figure]. Replaced by real photos later. */
    $tones = [['#DDE5D8', '#BFCDBC'], ['#EADFCB', '#D6C7AB'], ['#E3DFD6', '#CBC5B8'], ['#DCE3E1', '#BFCBC8']];
    [$photoColour, $figureColour] = $tones[$tone % count($tones)];
@endphp
<div {{ $attributes->merge(['class' => 'aspect-4/5 shrink-0 overflow-hidden']) }} style="background: {{ $photoColour }}">
    <svg viewBox="0 0 80 100" aria-hidden="true" class="block size-full">
        <circle cx="40" cy="41" r="14" fill="{{ $figureColour }}" />
        <path d="M13 100C13 78 25 66 40 66C55 66 67 78 67 100Z" fill="{{ $figureColour }}" />
    </svg>
</div>
