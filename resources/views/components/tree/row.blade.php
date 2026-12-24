@props(['words', 'person', 'href', 'chosen' => false, 'label' => true])
{{-- One person as a row: a circle is living, a silver leaf has passed away. --}}
<a href="{{ $href }}" data-tree-go data-p="{{ $person->slug }}" @if ($chosen) aria-current="true" @endif
    {{ $attributes->class(['kin-row', 'is-passed' => ! $words->isLiving($person)]) }}>
    <span aria-hidden="true" class="kin-badge">{{ $words->initial($person) }}</span>
    <span class="kin-text">
        <span class="kin-name">{{ $words->name($person) }}</span>
        <span class="kin-line">{{ $words->line($person, $label) }}</span>
    </span>
</a>
