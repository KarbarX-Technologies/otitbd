@php
    use App\Support\Kinship;

    $outline = 'inline-flex min-h-12 cursor-pointer items-center justify-center rounded-full border border-sage-mid bg-surface-raised px-5 text-center text-ui font-semibold text-sage hover:bg-sage-tint';
    $main = 'inline-flex min-h-12 cursor-pointer items-center justify-center rounded-full bg-sage px-5 text-center text-ui font-semibold text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $title = __('tree.whole_title', ['of' => Kinship::possessive($tree->page->name)]);
    $living = $layout->people()->filter($words->isLiving(...))->count();
@endphp
<x-layouts.app :title="$title" :noindex="true" mood="calm">
    <div data-tree data-chosen="{{ $chosen->slug }}" data-branch="{{ $layout->open['person']->slug ?? '' }}" class="kin mx-auto flex w-full max-w-340 flex-col gap-5 px-3.5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-16">
        @if (session('status'))
            <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ session('status') }}</p>
        @endif
        <div class="flex flex-col gap-4 lg:flex-row lg:flex-wrap lg:items-center lg:justify-between">
            <div>
                <h1 class="font-serif text-[25px] leading-normal text-ink md:text-[34px]">{{ $title }}</h1>
                <p class="flex flex-wrap items-center gap-x-5 gap-y-1 leading-[1.6]">
                    <span>{{ __('tree.whole_count', ['generations' => $words->number($layout->generations), 'count' => $words->number($layout->count())]) }}</span>
                    @foreach (['count_living' => $living, 'count_passed' => $layout->count() - $living] as $key => $count)
                        @if ($count > 0)
                            <span class="flex items-center gap-2 max-lg:hidden"><span aria-hidden="true" @class(['kin-key', 'is-passed' => $key === 'count_passed'])></span>{{ __('tree.'.$key, ['count' => $words->number($count)]) }}</span>
                        @endif
                    @endforeach
                </p>
                <ul aria-label="{{ __('tree.key') }}" class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-label text-muted lg:hidden">
                    <li class="flex items-center gap-1.5"><x-tree.rings class="h-3.5 w-5.5 text-sage" />{{ __('tree.couple') }}</li>
                    <li class="flex items-center gap-1.5"><span aria-hidden="true" class="kin-own-key"></span>{{ $tree->you?->is($layout->self) ? __('tree.your_line') : __('tree.line_of', ['of' => Kinship::possessive($words->name($layout->self))]) }}</li>
                    <li class="flex items-center gap-1.5"><span aria-hidden="true" class="kin-key is-passed"></span>{{ __('tree.passed') }}</li>
                </ul>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @include('tree.search')
                <div class="hidden gap-3 lg:flex">@include('tree.buttons')</div>
            </div>
        </div>

        <div class="items-start gap-8 lg:flex">
            <div class="min-w-0 grow">
                <div class="mx-auto w-full max-w-140 lg:hidden">@include('tree.branches')</div>
                <div class="hidden lg:block">@include('tree.columns')</div>
            </div>
            @include('tree.panel')
            @if (! $isPanelOpen && ($tree->you || $canAdd))
                <div class="kin-bar">@include('tree.buttons')</div>
            @endif
        </div>

        <a href="{{ $tree->url('memorials.family.both', ['person' => $chosen->slug]) }}" class="{{ $outline }} self-center">{{ __('tree.both') }}</a>
        @unless ($layout->isOwnSide())
            <a href="{{ $tree->url('memorials.family.tree') }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('tree.own_side') }}</a>
        @endunless
        <details class="glass sheet w-full max-w-190 self-center">
            <summary class="min-h-11 cursor-pointer font-medium text-ink">{{ __('tree.as_list') }}</summary>
            @include('tree.nested', ['items' => [$layout->root]])
        </details>
        @if ($tree->isFamily())
            <a href="{{ route('find.index') }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('find.title') }}</a>
        @endif
        @include('tree.share')
        @if ($tree->opensPage())
            <a href="{{ $tree->url('memorials.show') }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ $tree->page->isOwnPageWhileAlive() ? __('editor.own_badge') : __('tree.to_page', ['name' => $tree->page->name]) }}</a>
        @endif
        <p class="text-center text-meta leading-[1.6] text-muted">{{ __('tree.not_legal') }}</p>
    </div>
</x-layouts.app>
