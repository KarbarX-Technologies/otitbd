@can('growTree', $tree->page)
    <div class="flex flex-wrap items-center justify-center gap-x-5 text-ui font-medium text-sage">
        <a href="{{ route('occasions.index') }}" class="inline-flex min-h-11 items-center underline underline-offset-4">{{ __('occasions.title') }}</a>
        <a href="{{ route('occasions.create', ['page' => $tree->page->slug]) }}" class="inline-flex min-h-11 items-center gap-1 rounded-full bg-sage-tint px-4 hover:underline">
            <span aria-hidden="true">+</span> {{ __('occasions.create') }}
        </a>
    </div>
@endcan
