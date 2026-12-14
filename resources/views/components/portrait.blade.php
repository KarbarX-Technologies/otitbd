@props(['src' => null, 'alt' => '', 'tone' => 0, 'eager' => false])
{{-- A page's portrait (its first photo), or the placeholder when it has none. --}}
@if ($src)
    <img src="{{ $src }}" alt="{{ $alt }}" decoding="async" @if (! $eager) loading="lazy" @endif
        {{ $attributes->merge(['class' => 'aspect-4/5 shrink-0 bg-sage-tint object-cover object-top']) }}>
@else
    <x-portrait-placeholder :tone="$tone" {{ $attributes }} />
@endif
