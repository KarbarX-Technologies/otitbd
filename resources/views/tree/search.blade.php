{{-- A plain form; on the whole tree the script asks for the names while typing. "searchIn", "keep", "urlOf" and "list" are for another drawing. --}}
@php
    $list ??= null;
    $searchIn ??= 'memorials.family.tree';
    $keep ??= ['view' => 'branch', ...($layout->isOwnSide() ? [] : ['top' => $layout->top->slug])];
    $urlOf ??= fn ($person) => $layout->has($person) ? $layout->url($person) : $tree->url('memorials.family.tree', ['person' => $person->slug]);
@endphp
<search class="relative z-10 w-full lg:w-80">
    <form method="GET" action="{{ $tree->url($searchIn) }}" data-tree-search class="flex gap-2">
        @foreach ([...$tree->key(), 'person' => $chosen->slug, ...$keep] as $field => $value)
            <input type="hidden" name="{{ $field }}" value="{{ $value }}">
        @endforeach
        <label class="flex h-12.5 min-w-0 grow items-center gap-2.5 rounded-[14px] border border-field bg-surface-raised px-4 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-gold">
            <x-icon name="search" class="size-5 text-sage" />
            <span class="sr-only">{{ __('tree.search') }}</span>
            <input type="search" name="q" value="{{ $typed }}" maxlength="120" autocomplete="off" placeholder="{{ __('tree.search') }}" class="h-11 min-w-0 grow bg-transparent text-ui text-ink outline-none placeholder:text-muted">
        </label>
        <button type="submit" class="inline-flex min-h-12.5 cursor-pointer items-center rounded-[14px] border border-sage-mid bg-surface-raised px-4 text-ui font-medium text-sage hover:bg-sage-tint">{{ __('tree.search_button') }}</button>
    </form>
    <div data-tree-found aria-live="polite">
        @if ($typed !== '')
            <div class="absolute inset-x-0 top-14 rounded-[14px] border border-field bg-surface-raised p-1.5 shadow-raised">
                @foreach ($found->take(8) as $person)
                    @php($isPick = $list !== null && $tree->mayInvite($person))
                    @if ($isPick)<div class="kin-pick">@endif
                    <a href="{{ $urlOf($person) }}" data-tree-go @class(['kin-row', 'is-passed' => ! $words->isLiving($person)])>
                        <span aria-hidden="true" class="kin-badge">{{ $words->initial($person) }}</span>
                        <span class="kin-text"><span class="kin-name">{{ $words->name($person) }}</span><span class="kin-line">{{ $words->line($person) }}</span></span>
                    </a>
                    @if ($isPick)<x-tree.tick :list="$list" :person="$person" :name="$words->name($person)" /></div>@endif
                @endforeach
                @if ($found->isEmpty())
                    <p class="px-2.5 py-3 text-meta text-muted">{{ __('tree.search_none') }}</p>
                @elseif ($found->count() > 8)
                    <p class="px-2.5 py-2 text-label text-muted">{{ __('tree.search_more', ['count' => $words->number($found->count() - 8)]) }}</p>
                @endif
            </div>
        @endif
    </div>
</search>
