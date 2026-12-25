{{-- The phone's drawing: everyone from the eldest down, a card for each couple, one under the other. --}}
<ul class="kin-tree" data-tree-phone aria-label="{{ $title }}">
    @include('tree.rows', ['block' => $layout->root, 'runsOn' => false])
</ul>
<!-- /phone -->
