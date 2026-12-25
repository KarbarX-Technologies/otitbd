@props(['words', 'layout', 'person', 'chosen' => false, 'elsewhere' => false])
{{-- One person inside a phone's card: all of it opens the panel. Without a script the address leads back to this place. --}}
<a href="{{ $layout->url($person) }}#p-{{ $person->slug }}" data-tree-go @unless ($elsewhere) id="p-{{ $person->slug }}" data-p="{{ $person->slug }}" @endunless @if ($chosen) aria-current="true" @endif
    {{ $attributes->class(['kin-half', 'is-passed' => ! $words->isLiving($person), 'is-you' => $words->isYou($person)]) }}>
    <span aria-hidden="true" class="kin-badge">{{ $words->initial($person) }}</span>
    <span class="kin-text">
        <span class="kin-name">{{ $words->name($person) }}</span>
        <span class="kin-line">{{ $elsewhere ? __('tree.elsewhere') : $words->role($person) }}</span>
    </span>
</a>
