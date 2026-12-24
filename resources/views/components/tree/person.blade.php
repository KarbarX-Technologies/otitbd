@props(['tree', 'words', 'person', 'middle' => false, 'tile' => false, 'to' => null, 'chosen' => false, 'list' => null])
{{-- One person as a row, or a tile among the children: all of it is one link. The one in the middle opens their page or their own screen. With "to" it leads there, and says less. With a guest list, a tick stands in place of the letter of anyone who can be invited. --}}
@php
    $isLiving = $words->isLiving($person);
    $href = $to ?? ($middle ? ($tree->pageUrl($person) ?? ($tree->isInFamilyOf($person) ? route('people.show', $person) : null)) : $tree->url('memorials.family', ['person' => $person->slug]));
    $state = $isLiving ? 'tree.state_living' : ($tree->pageOf($person) ? 'tree.state_page' : 'tree.state_name');
    $isPick = $list !== null && $tree->mayInvite($person);
@endphp
@if ($isPick)<div class="kin-pick">@endif
<{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" @endif @if ($to) data-tree-go title="{{ $words->name($person) }}" @endif @if ($middle || $chosen) aria-current="true" @endif {{ $attributes->class([$tile ? 'kin-tile' : 'kin-row', 'is-passed' => ! $isLiving]) }}>
    <span aria-hidden="true" class="kin-badge">{{ $words->initial($person) }}</span>
    <span class="kin-text">
        <span class="kin-name">{{ $words->name($person) }}</span>
        <span class="kin-line">{{ $to ? $words->brief($person) : $words->line($person) }}</span>
        <span class="sr-only">{{ __($state) }}</span>
        @if ($middle && $href)<span class="kin-line underline underline-offset-4">{{ __($tree->pageUrl($person) ? 'tree.open_page' : 'tree.open_person') }}</span>@endif
    </span>
</{{ $href ? 'a' : 'div' }}>
@if ($isPick)<x-tree.tick :list="$list" :person="$person" :name="$words->name($person)" @class(['is-tile' => $tile]) /></div>@endif
