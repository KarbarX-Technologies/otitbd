@props(['paginator'])
@if ($paginator->hasPages())
    <nav aria-label="{{ __('admin.pages') }}" class="flex justify-between gap-3">
        @if ($paginator->previousPageUrl())
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex min-h-11 items-center text-ui font-medium underline decoration-sage-mid underline-offset-5">{{ __('admin.prev') }}</a>
        @else
            <span></span>
        @endif
        @if ($paginator->nextPageUrl())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex min-h-11 items-center text-ui font-medium underline decoration-sage-mid underline-offset-5">{{ __('admin.next') }}</a>
        @endif
    </nav>
@endif
