{{-- The chosen person: beside the tree on a computer; on a phone a sheet, once someone is tapped. --}}
@php
    use App\Support\Age;
    use App\Support\Phone;

    $shown = $tree->shown($chosen);
    $age = Age::of($shown);
    $facts = array_filter([
        [$age?->number(), __($shown->is_living ? 'tree.age_now' : 'tree.age_lived')],
        [$words->number($tree->childrenOf($chosen)->count()), __('tree.children_fact')],
        [$words->number($tree->siblingsOf($chosen)->count()), __('tree.siblings_fact')],
    ], fn (array $fact): bool => $fact[0] !== null && $fact[0] !== $words->number(0));
    $phone = $tree->phoneOf($chosen);
    // Nobody is asked for the number of a child; when the year is not known the form asks for it first.
    $mayAddPhone = ! $phone && ($age === null || $chosen->mayHavePhone()) && $tree->viewer?->can('changePhone', $chosen);
    $about = $words->about($chosen);
    $pageUrl = $tree->pageUrl($chosen);
    $more = 'inline-flex min-h-11 items-center justify-center text-center text-ui font-medium text-sage underline underline-offset-4';
@endphp
<section aria-labelledby="chosen-name" class="kin-panel">
    <div class="kin-person-heading flex items-start justify-between gap-3">
        <span @class(['shrink-0', 'is-passed' => ! $shown->is_living])><x-tree.badge :words="$words" :person="$chosen" class="is-large" /></span>
        <div class="min-w-0 grow">
            <h2 id="chosen-name" tabindex="-1" data-tree-name class="font-serif text-[22px] leading-normal wrap-anywhere text-ink outline-none lg:text-[25px]">{{ $words->name($chosen) }}</h2>
            @if ($words->label($chosen) !== '')
                <p class="font-medium text-sage">
                    @if ($tree->you && ! $words->isYou($chosen))
                        {{ __('find.yours', ['relation' => $words->label($chosen)]) }}
                    @elseif (! $tree->you && ! $chosen->is($tree->root))
                        {{ __('tree.relative_of', ['of' => App\Support\Kinship::possessive($words->name($tree->root)), 'relation' => $words->label($chosen)]) }}
                    @else
                        {{ $words->label($chosen) }}
                    @endif
                </p>
            @endif
            <p class="flex items-center gap-2 text-ui"><span aria-hidden="true" @class(['kin-key shrink-0', 'is-passed' => ! $shown->is_living])></span>{{ $shown->is_living ? __('tree.living') : implode(' · ', array_filter([__('tree.passed'), $words->life($chosen)])) }}@if ($shown->is_living && $age)<span class="-ml-1 lg:hidden">· {{ $age->text() }}</span>@endif</p>
        </div>
    </div>
    @include('tree.relatives')
    <details class="border-t border-line">
        <summary class="min-h-11 cursor-pointer py-2.5 text-ui font-medium text-sage">{{ __('tree.family_details') }}</summary>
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
            <p class="my-2 text-ui leading-[1.6]">{{ $about }}</p>
        @endif
        <p class="kin-gold text-label">{{ __('tree.line') }}</p>
        <ol class="kin-steps" data-trail="{{ implode(' ', array_column($layout->trail($chosen), 'slug')) }}" aria-label="{{ implode(' › ', $words->steps($layout, $chosen)) }}">
            @foreach ($words->steps($layout, $chosen) as $step)
                <li>{{ $step }}</li>
            @endforeach
        </ol>
    </details>
    @if ($phone)
        <div class="flex flex-col gap-1">
            <div class="flex gap-2.5 *:grow">
                <a href="tel:{{ $phone }}" aria-label="{{ __('tree.call_person', ['name' => $words->name($chosen)]) }}" class="{{ $main }} gap-1.5 whitespace-nowrap lg:px-1.5"><x-tree.phone-icon />{{ __('tree.call') }}</a>
                <a href="{{ Phone::whatsApp($phone) }}" rel="noopener noreferrer" class="{{ $outline }} gap-1.5 whitespace-nowrap lg:px-1.5"><svg aria-hidden="true" viewBox="0 0 24 24" class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M4 20l1.3-4A8 8 0 1 1 8.2 18.9z" /></svg>WhatsApp</a>
            </div>
            <p class="mt-1 text-center text-label text-balance text-muted">@digits(Phone::local($phone)) · {{ __('tree.phone_family_only') }}</p>
            @if ($tree->viewer?->can('changePhone', $chosen))
                <a href="{{ route('people.phone', $chosen) }}" class="{{ $more }} self-center">{{ __('tree.phone_change') }}</a>
            @endif
        </div>
    @elseif ($mayAddPhone)
        <a href="{{ route('people.phone', $chosen) }}" class="flex min-h-12.5 items-center justify-center gap-2 rounded-full border border-dashed border-sage-mid px-5 text-center text-ui font-semibold text-sage hover:bg-sage-tint"><x-tree.phone-icon />{{ __('tree.phone_add') }}</a>
    @endif
    <div class="flex flex-col gap-2.5 lg:hidden">
        @if ($pageUrl)
            <a href="{{ $pageUrl }}" class="{{ $main }}">{{ __('tree.open_page') }}</a>
        @elseif ($tree->isInFamilyOf($chosen))
            <a href="{{ route('people.show', $chosen) }}" class="{{ $main }}">{{ __('tree.open_person') }}</a>
        @endif
        <div class="grid auto-cols-fr grid-flow-col gap-2.5">
            <a href="{{ $tree->url('memorials.family', ['person' => $chosen->slug]) }}" class="{{ $outline }} px-3">{{ __('tree.close_only') }}</a>
            @if ($canAdd)
                <a href="{{ $tree->url('memorials.family.add', ['to' => $chosen->slug]) }}" rel="nofollow" class="{{ $outline }} px-3">{{ __('tree.add') }}</a>
            @endif
        </div>
    </div>
    @if ($pageUrl && ! $shown->is_living)
        <a href="{{ $pageUrl }}" class="{{ $main }} max-lg:hidden">{{ __('tree.open_memorial') }}</a>
    @endif
    @include('tree.invitations', ['isOpen' => true])
    <div class="flex flex-wrap justify-around gap-x-4">
        @if ($pageUrl && $shown->is_living)
            <a href="{{ $pageUrl }}" class="{{ $more }} max-lg:hidden">{{ __('tree.open_page') }}</a>
        @elseif ($tree->isInFamilyOf($chosen))
            <a href="{{ route('people.show', $chosen) }}" class="{{ $more }} max-lg:hidden">{{ __('tree.open_person') }}</a>
        @endif
        <a href="{{ $tree->url('memorials.family', ['person' => $chosen->slug]) }}" class="{{ $more }} max-lg:hidden">{{ __('tree.close_only') }}</a>
        @if ($other = $layout->otherFamily($chosen))
            <a href="{{ $tree->url('memorials.family.tree', ['person' => $chosen->slug, 'top' => $layout::eldestOf($tree, $other)->slug]) }}" class="{{ $more }}">{{ __('tree.other_side', ['of' => App\Support\Kinship::possessive($words->name($chosen))]) }}</a>
        @endif
    </div>
</section>
