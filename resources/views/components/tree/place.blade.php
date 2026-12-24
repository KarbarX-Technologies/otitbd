@props(['tree', 'to', 'as' => null])
{{-- An empty place that asks to be filled. --}}
<a href="{{ $as ? $tree->url('memorials.family.add', ['to' => $to->slug, 'as' => $as->value]) : $tree->url('memorials.family.children', ['to' => $to->slug]) }}" rel="nofollow" {{ $attributes->class(['flex min-w-0 flex-col items-center justify-end gap-2']) }}>
    <span aria-hidden="true" class="tree-badge is-empty">+</span>
    <span class="text-meta font-medium text-sage rounded-full bg-surface-raised px-3 py-0.5"><span class="sr-only">{{ __('tree.add') }}: </span>{{ $as?->label($to->gender) ?? __('tree.child') }}</span>
</a>
