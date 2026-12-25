@props(['person', 'caption', 'plain' => false])
{{-- One family's entry of someone, as it is shown to the other family. --}}
@php($facts = $person->facts())
<div {{ $attributes->class(['flex flex-col gap-1 text-center', 'glass sheet' => ! $plain]) }}>
    <p class="text-meta text-muted">{{ $caption }}</p>
    <p class="font-serif text-xl font-medium text-ink wrap-anywhere">{{ $facts->name }}</p>
    <x-life-years :memorial="$facts" class="text-meta" />
</div>
