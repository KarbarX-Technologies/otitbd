{{-- The chosen person: beside the tree on a computer; on a phone a sheet, once someone is tapped. --}}
@php
    use App\Support\Age;

    $shown = $tree->shown($chosen);
    $age = Age::of($shown);
    $facts = array_filter([
        [$age?->number(), __($shown->is_living ? 'tree.age_now' : 'tree.age_lived')],
        [$words->number($tree->childrenOf($chosen)->count()), __('tree.children_fact')],
        [$words->number($tree->siblingsOf($chosen)->count()), __('tree.siblings_fact')],
    ], fn (array $fact): bool => $fact[0] !== null && $fact[0] !== $words->number(0));
    $about = $words->about($chosen);
    $pageUrl = $tree->pageUrl($chosen);
    $more = 'inline-flex min-h-11 items-center justify-center text-center text-ui font-medium text-sage underline underline-offset-4';
@endphp
<section aria-labelledby="chosen-name" @class(['kin-panel', 'is-shut' => ! $isPanelOpen])>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 id="chosen-name" tabindex="-1" data-tree-name class="font-serif text-[22px] leading-normal wrap-anywhere text-ink outline-none lg:text-[25px]">{{ $words->name($chosen) }}</h2>
            @if ($words->label($chosen) !== '')
                <p>{{ $words->label($chosen) }}</p>
            @endif
            <p class="flex items-center gap-2 text-ui"><span aria-hidden="true" @class(['kin-key shrink-0', 'is-passed' => ! $shown->is_living])></span>{{ $shown->is_living ? __('tree.living') : implode(' · ', array_filter([__('tree.passed'), $words->life($chosen)])) }}</p>
        </div>
        <a href="{{ $layout->url($chosen, panel: false) }}" data-tree-go aria-label="{{ __('tree.close') }}" class="flex size-11 shrink-0 items-center justify-center rounded-full border border-field text-ink lg:hidden">
            <svg aria-hidden="true" viewBox="0 0 16 16" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 3l10 10M13 3L3 13" /></svg>
        </a>
    </div>
    @if ($facts !== [])
        <dl class="grid grid-cols-3 border-y border-line">
            @foreach ($facts as [$value, $name])
                <div class="flex flex-col-reverse justify-end py-2">
                    <dt class="text-label text-muted">{{ $name }}</dt>
                    <dd class="text-lg leading-[1.4] font-semibold text-ink">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    @endif
    @if ($about !== '')
        <p class="text-ui leading-[1.6]">{{ $about }}</p>
    @endif
    <div class="grow">
        <p class="kin-gold text-label">{{ __('tree.line') }}</p>
        <ol class="kin-steps">
            @foreach ($words->steps($layout, $chosen) as $step)
                <li>{{ $step }}</li>
            @endforeach
        </ol>
    </div>
    @if ($pageUrl && ! $shown->is_living)
        <a href="{{ $pageUrl }}" class="{{ $main }}">{{ __('tree.open_memorial') }}</a>
    @endif
    <div class="flex flex-wrap justify-around gap-x-4">
        @if ($pageUrl && $shown->is_living)
            <a href="{{ $pageUrl }}" class="{{ $more }}">{{ __('tree.open_page') }}</a>
        @elseif ($tree->isInFamilyOf($chosen))
            <a href="{{ route('people.show', $chosen) }}" class="{{ $more }}">{{ __('tree.open_person') }}</a>
        @endif
        <a href="{{ $tree->url('memorials.family', ['person' => $chosen->slug]) }}" class="{{ $more }}">{{ __('tree.close_only') }}</a>
        @if ($other = $layout->otherFamily($chosen))
            <a href="{{ $tree->url('memorials.family.tree', ['person' => $chosen->slug, 'top' => $layout::eldestOf($tree, $other)->slug]) }}" class="{{ $more }}">{{ __('tree.other_side', ['of' => App\Support\Kinship::possessive($words->name($chosen))]) }}</a>
        @endif
    </div>
</section>
