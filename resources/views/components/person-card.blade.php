@props(['person', 'variant' => 'row', 'tone' => 0])
@php($isTile = $variant === 'tile')
<a href="{{ route('memorials.show', $person['slug']) }}" @class([
    'flex text-body hover:border-sage-mid',
    'h-full flex-col gap-2 rounded-card border border-line bg-surface p-3 shadow-card md:p-3.5' => $isTile,
    'items-center gap-3.5 border-b border-line py-3.5 md:gap-4.5 md:rounded-card md:border md:bg-surface md:p-4.5 md:shadow-card' => ! $isTile,
])>
    <x-portrait :src="$person['photo'] ?? null" :alt="$person['name']" :tone="$tone" :class="$isTile ? 'mb-2.5 w-full rounded-field' : 'w-16 rounded-[10px] md:w-21 md:shadow-raised'" />

    <span @class(['flex min-w-0 flex-col', 'gap-2' => $isTile])>
        @if ($isTile && $person['anniversary'])
            <span @class([
                'self-start rounded-full px-3 py-0.75 text-label leading-normal',
                'bg-gold-tint text-gold' => $person['anniversary'] === 'death',
                'bg-sage-tint text-sage' => $person['anniversary'] === 'birth',
            ])>{{ __('home.'.$person['anniversary'].'_anniversary') }}</span>
        @endif
        <span @class(['font-serif leading-normal font-medium text-ink', 'text-[19px] md:text-[21px]' => $isTile, 'text-lg md:text-xl' => ! $isTile])>{{ $person['name'] }}</span>
        @if ($person['village'] && $person['district'])
            <span class="text-meta leading-[1.6] text-muted">{{ __('site.place', ['village' => $person['village'], 'district' => $person['district']]) }}</span>
        @elseif ($person['village'] || $person['district'])
            <span class="text-meta leading-[1.6] text-muted">{{ $person['village'] ? __('site.place_village', ['village' => $person['village']]) : $person['district'] }}</span>
        @endif
        @if ($person['born'] || $person['died'])
            <span @class(['leading-[1.6] tracking-[0.02em]', 'text-ui' => $isTile, 'text-base' => ! $isTile])>@digits(implode(' – ', array_filter([$person['born'], $person['died']])))@if ($person['age'] ?? null)<span class="text-muted"> · @digits($person['age'])</span>@endif</span>
        @endif
    </span>
</a>
