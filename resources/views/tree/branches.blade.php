{{-- The phone's drawing: everyone from the eldest down, a card for each couple, one under the other. --}}
<p class="mb-3 text-meta text-muted">{{ __('tree.explore') }}</p>
<ul class="kin-tree" data-tree-phone aria-label="{{ $title }}">
    @include('tree.rows', ['block' => $layout->root, 'runsOn' => false])
</ul>
<!-- /phone -->
