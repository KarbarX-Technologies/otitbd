@props(['tree', 'to', 'as' => null, 'tile' => false])
{{-- An empty place that asks to be filled. --}}
<a href="{{ $as ? $tree->url('memorials.family.add', ['to' => $to->slug, 'as' => $as->value]) : $tree->url('memorials.family.children', ['to' => $to->slug]) }}" rel="nofollow" {{ $attributes->class([$tile ? 'kin-tile' : 'kin-row', 'is-empty']) }}>
    <span aria-hidden="true" class="kin-badge">+</span>
    <span class="kin-text"><span class="sr-only">{{ __('tree.add') }}: </span><span class="kin-name">{{ $as?->label($to->gender) ?? __('tree.child') }}</span></span>
</a>
