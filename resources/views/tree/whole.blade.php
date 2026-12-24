@php
    use App\Support\Kinship;
    use App\Support\TreeLayout;

    $outline = 'inline-flex min-h-12 cursor-pointer items-center justify-center rounded-button border border-sage-mid bg-surface-raised px-6 text-center text-ui font-medium text-sage hover:bg-sage-tint';
    $title = __('tree.whole_title', ['of' => Kinship::possessive($tree->page->name)]);
    $wreath = $layout->count() <= 12;
@endphp
<x-layouts.app :title="$title" :noindex="true" mood="calm">
    <div class="flex flex-col items-center gap-6 px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex flex-col gap-1 text-center">
            <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ $title }}</h1>
            <p class="leading-[1.7]">@digits(__('tree.whole_count', ['generations' => $layout->generations, 'count' => $layout->count()]))</p>
        </div>
        <div class="flex flex-wrap justify-center gap-2.5">
            @if ($canAdd)
                <a href="{{ $tree->url('memorials.family.add', ['to' => $middle->slug]) }}" rel="nofollow" class="inline-flex min-h-12 items-center justify-center rounded-button bg-sage px-6 text-ui font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised">{{ __('tree.add') }}</a>
            @endif
            <a href="{{ $tree->url('memorials.family', ['person' => $middle->slug]) }}" class="{{ $outline }}">{{ __('tree.close_only') }}</a>
        </div>
        <ul class="glass flex flex-wrap justify-center gap-x-6 gap-y-2 rounded-card px-5 py-2.5 text-meta">
            @foreach (['is-page' => 'tree.state_page', 'is-leaf' => 'tree.state_name', ...($tree->isFamily() ? ['is-living' => 'tree.state_living'] : [])] as $shape => $text)
                <li class="flex items-center gap-2"><span aria-hidden="true" class="tree-badge is-key {{ $shape }}"></span>{{ __($text) }}</li>
            @endforeach
        </ul>

        {{-- Wider than the screen: it scrolls sideways in its own box, with the middle person in view (app.js). --}}
        <div class="w-full overflow-x-auto pb-4" tabindex="0" role="region" aria-label="{{ $title }}" data-tree-middle="{{ $layout->xOf($middle) }}">
            <div class="relative mx-auto" style="width: {{ $layout->width }}px; height: {{ $layout->height }}px">
                <svg width="{{ $layout->width }}" height="{{ $layout->height }}" aria-hidden="true" class="tree-line absolute inset-0" style="height: {{ $layout->height }}px">
                    @foreach ($layout->branches as $branch)
                        <path d="{{ $branch['path'] }}" />
                        @if ($branch['leaf'])
                            <path class="tree-leaves" transform="translate({{ $branch['leaf'][0] }} {{ $branch['leaf'][1] }})" d="M0 0C-5-12-15-14-22-11C-19-2-9 3 0 0ZM0 0C5-12 15-14 22-11C19-2 9 3 0 0Z" />
                        @endif
                    @endforeach
                </svg>
                @foreach ($layout->cards as $card)
                    @php($shown = $tree->shown($card['person']))
                    <div class="absolute px-2" style="left: {{ $card['x'] - TreeLayout::COLUMN / 2 }}px; top: {{ $card['y'] }}px; width: {{ TreeLayout::COLUMN }}px">
                        @if ($card['pointer'])
                            {{-- Drawn once already: this one only points there. --}}
                            <a href="#p-{{ $card['person']->slug }}" class="tree-plate mt-6 block text-meta">{{ $shown->name }}<span class="block text-label text-sage">{{ __('tree.elsewhere') }}</span></a>
                        @else
                            <div id="p-{{ $card['person']->slug }}" class="flex flex-col items-center">
                                <x-tree.person :tree="$tree" :person="$card['person']" :label="$labels[$card['person']->id]" :middle="$card['person']->is($middle)" :wreath="$wreath" class="tree-card w-full" />
                                @if ($card['family'])
                                    <a href="{{ $tree->url('memorials.family.tree', ['person' => $card['person']->slug]) }}" class="mt-1 inline-flex min-h-11 items-center text-meta text-sage underline underline-offset-4">{{ __('tree.their_family') }}</a>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <details class="glass sheet w-full max-w-190">
            <summary class="min-h-11 cursor-pointer font-medium text-ink">{{ __('tree.as_list') }}</summary>
            @include('tree.nested', ['items' => $layout->nested])
        </details>
        <a href="{{ $tree->url('memorials.show') }}" class="inline-flex min-h-11 items-center text-ui text-sage underline underline-offset-4">{{ $tree->page->isOwnPageWhileAlive() ? __('editor.own_badge') : __('tree.to_page', ['name' => $tree->page->name]) }}</a>
        <p class="text-center text-meta leading-[1.6] text-muted">{{ __('tree.not_legal') }}</p>
    </div>
</x-layouts.app>
