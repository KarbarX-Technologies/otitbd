{{-- The open branch on a phone: a person, each partner, and under each partner their children. --}}
<li class="kin-item">
    @if ($block['pointer'])
        <a href="{{ $layout->url($block['person']) }}" data-tree-go class="kin-row">
            <span aria-hidden="true" class="kin-badge">{{ $words->initial($block['person']) }}</span>
            <span class="kin-text"><span class="kin-name">{{ $words->name($block['person']) }}</span><span class="kin-line">{{ __('tree.elsewhere') }}</span></span>
        </a>
    @else
        <x-tree.row :words="$words" :layout="$layout" :person="$block['person']" :href="$layout->url($block['person'])" :chosen="$block['person']->is($chosen)" @class(['has-more' => $block['groups'] !== []]) />
        @if ($phone = $tree->phoneOf($block['person']))
            <a href="tel:{{ $phone }}" class="kin-call" aria-label="{{ __('tree.call_person', ['name' => $words->name($block['person'])]) }}"><x-tree.phone-icon /></a>
        @endif
        @foreach ($block['groups'] as $group)
            @if ($group['partner'])
                <x-tree.row :words="$words" :layout="$layout" :person="$group['partner']" :href="$layout->url($group['partner'])" :chosen="$group['partner']->is($chosen)" @class(['is-beside' => $loop->first, 'has-more' => $group['children'] !== []]) />
                @if ($phone = $tree->phoneOf($group['partner']))
                    <a href="tel:{{ $phone }}" class="kin-call" aria-label="{{ __('tree.call_person', ['name' => $words->name($group['partner'])]) }}"><x-tree.phone-icon /></a>
                @endif
            @endif
            @if ($group['children'] !== [])
                <ul class="kin-list">
                    @foreach ($group['children'] as $child)
                        @include('tree.rows', ['block' => $child])
                    @endforeach
                </ul>
            @endif
        @endforeach
    @endif
</li>
