@props(['person', 'variant' => 'row', 'tone' => 0])
@php
    /* Placeholder photo tones from the mockup: [background, figure]. Replaced by real photos later. */
    $tones = [['#DDE5D8', '#BFCDBC'], ['#EADFCB', '#D6C7AB'], ['#E3DFD6', '#CBC5B8'], ['#DCE3E1', '#BFCBC8']];
    [$photoColour, $figureColour] = $tones[$tone % count($tones)];
    $isTile = $variant === 'tile';
@endphp
<a href="{{ route('memorials.show', $person['slug']) }}" @class([
    'flex text-body hover:border-sage-mid',
    'h-full flex-col gap-2 rounded-card border border-line bg-surface p-3 shadow-card md:p-3.5' => $isTile,
    'items-center gap-3.5 border-b border-line py-3.5 md:gap-4.5 md:rounded-card md:border md:bg-surface md:p-4.5 md:shadow-card' => ! $isTile,
])>
    <div @class([
        'aspect-4/5 shrink-0 overflow-hidden',
        'mb-2.5 w-full rounded-field' => $isTile,
        'w-16 rounded-[10px] md:w-21 md:shadow-raised' => ! $isTile,
    ]) style="background: {{ $photoColour }}">
        <svg viewBox="0 0 80 100" aria-hidden="true" class="block size-full">
            <circle cx="40" cy="41" r="14" fill="{{ $figureColour }}" />
            <path d="M13 100C13 78 25 66 40 66C55 66 67 78 67 100Z" fill="{{ $figureColour }}" />
        </svg>
    </div>

    <span @class(['flex min-w-0 flex-col', 'gap-2' => $isTile])>
        @if ($isTile && $person['anniversary'])
            <span @class([
                'self-start rounded-full px-3 py-0.75 text-label leading-normal',
                'bg-gold-tint text-gold' => $person['anniversary'] === 'death',
                'bg-sage-tint text-sage' => $person['anniversary'] === 'birth',
            ])>{{ __('home.'.$person['anniversary'].'_anniversary') }}</span>
        @endif
        <span @class(['font-serif leading-normal font-medium text-ink', 'text-[19px] md:text-[21px]' => $isTile, 'text-lg md:text-xl' => ! $isTile])>{{ $person['name'] }}</span>
        <span class="text-meta leading-[1.6] text-muted">{{ __('site.place', ['village' => $person['village'], 'district' => $person['district']]) }}</span>
        <span @class(['leading-[1.6] tracking-[0.02em]', 'text-ui' => $isTile, 'text-base' => ! $isTile])>@digits($person['born'].' – '.$person['died'])</span>
    </span>
</a>
