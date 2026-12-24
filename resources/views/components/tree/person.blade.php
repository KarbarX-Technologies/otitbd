@props(['tree', 'person', 'label' => '', 'middle' => false, 'wreath' => true])
{{-- One person: the whole card is one link. The one in the middle opens their page or their own screen. --}}
@php
    $shown = $tree->shown($person);
    $isYou = $tree->you?->is($person) ?? false;
    $href = $middle ? ($tree->pageUrl($person) ?? ($tree->isInFamilyOf($person) ? route('people.show', $person) : null)) : $tree->url('memorials.family', ['person' => $person->slug]);
    $state = $tree->pageOf($person) && ! $shown->is_living ? 'tree.state_page' : ($shown->is_living ? 'tree.state_living' : 'tree.state_name');
@endphp
<{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class(['flex min-w-0 flex-col items-center justify-end gap-2']) }}>
    <x-tree.badge :tree="$tree" :person="$person" :middle="$middle" :wreath="$wreath" />
    <span @class(['tree-plate', 'is-middle' => $middle, 'is-you' => $isYou && ! $middle])>
        <span class="block text-ui leading-[1.5] font-medium">{{ $shown->name }}</span>
        @if ($label !== '')<span @class(['block text-meta leading-[1.5]', 'text-sage' => ! $middle])>{{ $label }}</span>@endif
        <x-life-years :memorial="$shown" class="block text-label leading-[1.5]" />
        <span class="sr-only">{{ __($state) }}</span>
        @if ($middle && $href)<span class="mt-1 block text-meta underline underline-offset-4">{{ __($tree->pageUrl($person) ? 'tree.open_page' : 'tree.open_person') }}</span>@endif
    </span>
</{{ $href ? 'a' : 'div' }}>
