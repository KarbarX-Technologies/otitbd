@props(['tree', 'words', 'person', 'middle' => false, 'tile' => false])
{{-- One person as a row, or a tile among the children: all of it is one link. The one in the middle opens their page or their own screen. --}}
@php
    $isLiving = $words->isLiving($person);
    $href = $middle ? ($tree->pageUrl($person) ?? ($tree->isInFamilyOf($person) ? route('people.show', $person) : null)) : $tree->url('memorials.family', ['person' => $person->slug]);
    $state = $isLiving ? 'tree.state_living' : ($tree->pageOf($person) ? 'tree.state_page' : 'tree.state_name');
@endphp
<{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" @endif @if ($middle) aria-current="true" @endif {{ $attributes->class([$tile ? 'kin-tile' : 'kin-row', 'is-passed' => ! $isLiving]) }}>
    <span aria-hidden="true" class="kin-badge">{{ $words->initial($person) }}</span>
    <span class="kin-text">
        <span class="kin-name">{{ $words->name($person) }}</span>
        <span class="kin-line">{{ $words->line($person) }}</span>
        <span class="sr-only">{{ __($state) }}</span>
        @if ($middle && $href)<span class="kin-line underline underline-offset-4">{{ __($tree->pageUrl($person) ? 'tree.open_page' : 'tree.open_person') }}</span>@endif
    </span>
</{{ $href ? 'a' : 'div' }}>
