@php
    use App\Support\Kinship;

    $outline = 'inline-flex min-h-12 cursor-pointer items-center justify-center rounded-full border border-sage-mid bg-surface-raised px-5 text-center text-ui font-semibold text-sage hover:bg-sage-tint';
    $main = 'inline-flex min-h-12 cursor-pointer items-center justify-center rounded-full bg-sage px-5 text-center text-ui font-semibold text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $title = __('tree.whole_title', ['of' => Kinship::possessive($tree->page->name)]);
    $treeUrl = fn ($one, $mode = 'focus') => $tree->url('memorials.family.tree', ['person' => $one->slug, ...($mode === 'focus' ? [] : ['mode' => $mode])]);
    $children = $tree->childrenOf($chosen);
    $parents = $tree->parentsOf($chosen);
    $living = $layout->people()->filter($words->isLiving(...))->count();
@endphp
<x-layouts.app :title="$title" :noindex="true" mood="calm">
    <div data-tree data-chosen="{{ $chosen->slug }}" data-mode="{{ $descendants ? 'descendants' : ($overview ? 'whole' : 'focus') }}" class="kin kin-explorer">
        @if (session('status'))
            <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ session('status') }}</p>
        @endif
        <div class="kin-title">
            <h1 class="font-serif text-[23px] wrap-anywhere text-ink md:text-[28px]">{{ $title }}</h1>
            <div class="flex flex-wrap items-center gap-x-5">
                <a href="{{ $tree->url('memorials.family.both', ['person' => $chosen->slug]) }}" class="inline-flex min-h-11 items-center text-ui font-medium text-sage underline underline-offset-4">{{ __('tree.both') }}</a>
                @include('tree.occasion-links')
            </div>
        </div>
        @include('tree.navigator')
        <div class="kin-workspace">
            @if ($overview)
                @include('tree.map')
            @else
                @include('tree.focus')
            @endif
            @include('tree.panel')
        </div>
        <nav class="kin-recent" data-recent hidden aria-label="{{ __('tree.recent') }}">
            <span class="text-muted">{{ __('tree.recent') }}</span>
        </nav>
        @if ($tree->you || $canAdd)
            <div class="kin-bar">@include('tree.buttons')</div>
        @endif
        <div class="kin-extras">
            <details class="glass sheet w-full max-w-140">
                <summary class="min-h-11 cursor-pointer font-medium text-ink">{{ __('tree.as_list') }}</summary>
                <p>{{ __('tree.whole_count', ['generations' => $words->number($layout->generations), 'count' => $words->number($layout->count())]) }}</p>
                @foreach (['count_living' => $living, 'count_passed' => $layout->count() - $living] as $key => $count)
                    @if ($count > 0)
                        <span class="mr-3 text-meta">{{ __('tree.'.$key, ['count' => $words->number($count)]) }}</span>
                    @endif
                @endforeach
                <p class="my-3 flex items-center gap-2 text-meta"><span aria-hidden="true" class="kin-own-key"></span>{{ $tree->you?->is($layout->self) ? __('tree.your_line') : __('tree.line_of', ['of' => Kinship::possessive($words->name($layout->self))]) }}</p>
                @include('tree.branches')
            </details>
            @unless ($layout->isOwnSide())
                <a href="{{ $tree->url('memorials.family.tree') }}" class="inline-flex min-h-11 items-center text-ui text-sage underline underline-offset-4">{{ __('tree.own_side') }}</a>
            @endunless
            @if ($tree->isFamily())
                <a href="{{ route('find.index') }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('find.title') }}</a>
            @endif
            @include('tree.share')
            @if ($tree->opensPage())
                <a href="{{ $tree->url('memorials.show') }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ $tree->page->isOwnPageWhileAlive() ? __('editor.own_badge') : __('tree.to_page', ['name' => $tree->page->name]) }}</a>
            @endif
        </div>
        <p class="text-center text-meta leading-[1.6] text-muted">{{ __('tree.not_legal') }}</p>
    </div>
</x-layouts.app>
