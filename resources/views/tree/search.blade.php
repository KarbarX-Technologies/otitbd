{{-- The same GET form works with and without live results. --}}
@php
    $searchIn ??= 'memorials.family.tree';
    $keep ??= ['view' => 'branch', ...($layout->isOwnSide() ? [] : ['top' => $layout->top->slug])];
@endphp
<search class="relative w-full">
    <form method="GET" action="{{ $tree->url($searchIn) }}" data-tree-search class="flex gap-2">
        @foreach ([...$tree->key(), 'person' => $chosen->slug, ...$keep] as $field => $value)
            <input type="hidden" name="{{ $field }}" value="{{ $value }}">
        @endforeach
        <label class="flex h-12.5 min-w-0 grow items-center gap-2.5 rounded-[14px] border border-field bg-surface-raised px-4 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-gold">
            <x-icon name="search" class="size-5 text-sage" />
            <span class="sr-only">{{ __('tree.search') }}</span>
            <input type="search" name="q" value="{{ $typed }}" maxlength="120" autocomplete="off" placeholder="{{ __('tree.search') }}" class="h-11 min-w-0 grow bg-transparent text-ui text-ink outline-none placeholder:text-muted">
        </label>
        <button type="submit" aria-label="{{ __('tree.search_button') }}" class="inline-flex min-h-12.5 cursor-pointer items-center rounded-[14px] border border-sage-mid bg-surface-raised px-4 text-ui font-medium text-sage hover:bg-sage-tint">
            <span>{{ __('tree.search_button') }}</span>
        </button>
    </form>
    @include('tree.results')
</search>
