@props(['words', 'person'])
{{-- The face beside a name: their photo when this viewer may see it, else the first letter. The shape (circle or picture frame) comes from the parent's is-passed. --}}
@php($photo = $words->photo($person))
<span aria-hidden="true" {{ $attributes->class('kin-badge') }}>@if ($photo)<img src="{{ $photo }}" alt="" loading="lazy" decoding="async">@else{{ $words->initial($person) }}@endif</span>
