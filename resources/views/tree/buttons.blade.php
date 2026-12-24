@if ($tree->you)
    <a href="{{ $tree->url('memorials.family.tree', ['person' => $tree->you->slug, 'view' => 'branch']) }}" data-tree-go class="{{ $outline }}">{{ __('tree.to_me') }}</a>
@endif
@if ($canAdd)
    <a href="{{ $tree->url('memorials.family.add', ['to' => $chosen->slug]) }}" rel="nofollow" class="{{ $main }}">{{ __('tree.add') }}</a>
@endif
