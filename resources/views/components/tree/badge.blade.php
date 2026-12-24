@props(['tree', 'person', 'middle' => false, 'row' => false, 'wreath' => true])
{{-- Shape carries the meaning: an arch has a page, a leaf has passed away with only a name, a circle is living. --}}
@php
    $page = $tree->pageOf($person);
    $name = $tree->shown($person)->name;
    preg_match('/^\p{L}(?:\x{09CD}\p{L})*\p{M}*/u', $name, $letter);
@endphp
@if ($page !== null && ! $row)
    <x-scene.frame :person="['photo' => $page->portrait?->thumbUrl(), 'name' => '']" small :wreath="$wreath" @class(['arch-tree', 'is-middle' => $middle]) />
@else
    <span aria-hidden="true" @class(['tree-badge', 'is-row' => $row, $page !== null ? 'is-arch' : ($tree->shown($person)->is_living ? 'is-living' : 'is-leaf')])>{{ $letter[0] ?? '' }}</span>
@endif
