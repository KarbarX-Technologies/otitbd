@props(['name'])
{{-- The first letter with its signs and joined letters: না, শ্রা. --}}
@php(preg_match('/^\p{L}(?:\x{09CD}\p{L})*\p{M}*/u', $name, $letter))
<span aria-hidden="true" class="inline-flex size-11 shrink-0 items-center justify-center rounded-full border border-sage-mid bg-sage-tint font-serif text-lg text-ink">{{ $letter[0] ?? '' }}</span>
