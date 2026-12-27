@php
    $list = $bracket->list ?? null;
    $urlOf = isset($bracket) ? $bracket->url(...) : fn ($person) => $layout->has($person) ? $layout->url($person) : $tree->url('memorials.family.tree', ['person' => $person->slug]);
@endphp
<div data-tree-found aria-live="polite">
    @if ($typed !== '')
        <div class="absolute inset-x-0 top-14 max-h-[48dvh] overflow-y-auto overscroll-contain rounded-[14px] border border-field bg-surface-raised p-1.5 shadow-raised">
            @foreach ($found->take(8) as $person)
                @php($isPick = $list !== null && $tree->mayInvite($person))
                @if ($isPick)<div class="kin-pick">@endif
                <a href="{{ $urlOf($person) }}" data-tree-go @class(['kin-row', 'is-passed' => ! $words->isLiving($person)])>
                    <x-tree.badge :words="$words" :person="$person" />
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
