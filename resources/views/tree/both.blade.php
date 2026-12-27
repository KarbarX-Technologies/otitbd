@php
    use App\Support\FamilyBracket;
    use App\Support\Kinship;
    use App\Support\Phone;

    $outline = 'inline-flex min-h-12 cursor-pointer items-center justify-center rounded-full border border-sage-mid bg-surface-raised px-5 text-center text-ui font-semibold text-sage hover:bg-sage-tint';
    $main = 'inline-flex min-h-12 cursor-pointer items-center justify-center rounded-full bg-sage px-5 text-center text-ui font-semibold text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $more = 'inline-flex min-h-11 items-center text-ui font-medium text-sage underline underline-offset-4';
    $title = __('tree.title', ['of' => Kinship::possessive($words->names(collect($bracket->middle)))]);
    $living = $tree->people->filter($words->isLiving(...))->count();
    $pageUrl = $tree->pageUrl($chosen);
    $phone = $tree->phoneOf($chosen);
    $searchOptions = ['searchIn' => 'memorials.family.both', 'keep' => [...($bracket->partner ? ['with' => $bracket->partner->slug] : []), ...$bracket->listKey()]];
@endphp
<x-layouts.app :title="$title" :noindex="true" mood="calm">
    <div data-bracket data-chosen="{{ $chosen->slug }}" data-name="{{ $words->name($chosen) }}" class="kin mx-auto flex w-full max-w-340 flex-col gap-5 px-3.5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-16">
        @if ($bracket->list)
            <section aria-label="{{ __('occasions.picking') }}" class="kin-picking flex-wrap lg:-order-3">
                <div class="min-w-0 flex-1">
                    <p class="line-clamp-2 font-serif text-lg leading-normal wrap-anywhere text-ink">{{ $bracket->list->name }}</p>
                    <p class="text-ui" role="status">{{ $guestCount === 0 ? __('occasions.pick_hint') : $words->count('occasions.guests', $guestCount) }}</p>
                </div>
                @include('tree.search-menu', $searchOptions)
                <a data-picking-done href="{{ route('occasions.show', $bracket->list) }}" class="{{ $main }} shrink-0">{{ __('occasions.done') }}</a>
            </section>
        @endif
        <div class="flex flex-col gap-4 lg:-order-2 lg:flex-row lg:flex-wrap lg:items-center lg:justify-between">
            <div>
                <h1 class="font-serif text-[25px] leading-normal text-ink md:text-[34px]">{{ $title }}</h1>
                <p class="flex flex-wrap items-center gap-x-5 gap-y-1 leading-[1.6]">
                    <span>{{ $words->count('tree.people', $tree->people->count()) }}</span>
                    @foreach (['count_living' => $living, 'count_passed' => $tree->people->count() - $living] as $key => $count)
                        @if ($count > 0)
                            <span class="flex items-center gap-2"><span aria-hidden="true" @class(['kin-key', 'is-passed' => $key === 'count_passed'])></span>{{ __('tree.'.$key, ['count' => $words->number($count)]) }}</span>
                        @endif
                    @endforeach
                </p>
            </div>
            <div class="relative flex flex-wrap items-center gap-3">
                @unless ($bracket->list)
                    @include('tree.search-menu', $searchOptions)
                @endunless
                @if ($tree->you && ! $tree->you->is($chosen))
                    <a href="{{ $bracket->url($tree->you) }}" data-tree-go class="{{ $outline }}">{{ __('tree.to_me') }}</a>
                @endif
                @unless ($bracket->list)
                    @include('tree.occasion-links')
                    <a href="{{ $tree->url('memorials.family.tree', ['person' => $chosen->slug]) }}" class="{{ $outline }}">{{ __('tree.whole') }}</a>
                @endunless
            </div>
        </div>

        {{-- The script fills this with the people passed on the way here. --}}
        <nav data-bracket-trail hidden aria-label="{{ __('tree.came_by') }}" class="kin-trail text-ui lg:-order-2"><span class="kin-gold">{{ __('tree.came_by') }}:</span></nav>

        {{-- A computer: the families side by side. A wide drawing scrolls sideways. --}}
        <div class="kin-board hidden lg:block" data-board tabindex="0" role="region" aria-label="{{ __('tree.both_view') }}">
            <div class="kin-world" style="width: {{ $bracket->width }}px; height: {{ $bracket->height }}px">
                <svg aria-hidden="true" width="{{ $bracket->width }}" height="{{ $bracket->height }}" class="kin-lines absolute inset-0">
                    @foreach (collect($bracket->lines)->sortBy('isChosen') as $line)
                        <path @class(['is-open', 'is-hot' => $line['isChosen']]) @if ($line['isEmpty']) stroke-dasharray="3 6" @endif d="{{ $line['path'] }}" />
                    @endforeach
                </svg>
                @foreach ($bracket->labels as $label)
                    <p @class(['kin-label', 'is-title' => $label['isTitle']]) style="left: {{ $label['x'] }}px; top: {{ $label['y'] }}px; width: {{ $label['isTitle'] ? FamilyBracket::CARD : FamilyBracket::CARD - 28 }}px" title="{{ $label['text'] }}">{{ $label['text'] }}</p>
                @endforeach
                @foreach ($bracket->cards as $card)
                    <div @class(['kin-card', 'is-middle' => $card['isMiddle']]) style="left: {{ $card['x'] }}px; top: {{ $card['y'] }}px; width: {{ FamilyBracket::CARD }}px">
                        @foreach ($card['people'] as $person)
                            <x-tree.person :tree="$tree" :words="$words" :person="$person" :to="$bracket->url($person)" :list="$bracket->list" :chosen="$person->is($chosen)" />
                        @endforeach
                    </div>
                @endforeach
                @foreach ($bracket->places as $place)
                    <div class="kin-card" style="left: {{ $place['x'] }}px; top: {{ $place['y'] }}px; width: {{ FamilyBracket::CARD }}px"><x-tree.place :tree="$tree" :to="$place['to']" :as="$place['as']" /></div>
                @endforeach
            </div>
        </div>

        {{-- A phone: the same upright, one family above the couple and the other below. --}}
        <div class="mx-auto flex w-full max-w-140 flex-col lg:hidden">
            @include('tree.bracket-half', ['half' => $bracket->halves[0], 'isBelow' => false])
            <div class="kin-couple is-middle" data-middle-card>
                @foreach ($bracket->middle as $person)
                    <x-tree.person :tree="$tree" :words="$words" :person="$person" :to="$bracket->url($person)" :list="$bracket->list" :chosen="$person->is($chosen)" />
                @endforeach
            </div>
            @foreach ([
                [$words->count('tree.children_count', count($bracket->children)), $bracket->children],
                [$bracket->label('bracket_siblings', $chosen), $bracket->siblings],
                [$bracket->label('bracket_siblings', $bracket->halves[0]['of']), $bracket->halves[0]['siblings']],
                [$bracket->label('bracket_siblings', $bracket->halves[1]['of']), $bracket->halves[1]['siblings']],
            ] as [$label, $people])
                @if ($people !== [])
                    <h2 class="mt-3 mb-1 font-sans text-label font-semibold">{{ $label }}</h2>
                    <div class="kin-children" style="grid-template-columns: repeat({{ min(3, max(2, count($people))) }}, minmax(0, 1fr))">
                        @foreach ($people as $person)
                            <x-tree.person :tree="$tree" :words="$words" :person="$person" :to="$bracket->url($person)" :list="$bracket->list" tile />
                        @endforeach
                    </div>
                @endif
            @endforeach
            @include('tree.bracket-half', ['half' => $bracket->halves[1], 'isBelow' => true])
        </div>

        @if ($bracket->otherPartners !== [])
            <p class="flex flex-wrap items-center justify-center gap-x-5">
                @foreach ($bracket->otherPartners as $other)
                    <a href="{{ $bracket->urlWith($other) }}" data-tree-go class="{{ $more }}">{{ __('tree.bracket_with', ['name' => $words->name($other)]) }}</a>
                @endforeach
            </p>
        @endif

        {{-- At hand at the bottom of a phone; above the drawing on a computer, so that it covers nothing. --}}
        <section aria-labelledby="chosen-name" class="kin-strip lg:-order-1">
            <span aria-hidden="true" @class(['kin-face', 'is-passed' => ! $words->isLiving($chosen)])><x-tree.badge :words="$words" :person="$chosen" /></span>
            <div class="min-w-0 flex-1">
                <h2 id="chosen-name" tabindex="-1" class="font-serif text-xl leading-normal wrap-anywhere text-ink outline-none">{{ $words->name($chosen) }}</h2>
                <p class="text-ui">{{ $words->line($chosen) }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-x-5 gap-y-1">
                @if ($pageUrl)
                    <a href="{{ $pageUrl }}" class="{{ $words->isLiving($chosen) ? $more : $main }}">{{ __($words->isLiving($chosen) ? 'tree.open_page' : 'tree.open_memorial') }}</a>
                @endif
                @can('makePage', $chosen)
                    <a href="{{ route('memorials.create', ['person' => $chosen->slug]) }}" class="{{ $main }}">{{ __('tree.make_page') }}</a>
                @endcan
                @if ($phone)
                    <a href="tel:{{ $phone }}" class="{{ $outline }} gap-1.5" aria-label="{{ __('tree.call_person', ['name' => $words->name($chosen)]) }}"><x-tree.phone-icon />{{ __('tree.call') }}</a>
                @endif
                @if ($canAdd)
                    <a href="{{ $tree->url('memorials.family.add', ['to' => $chosen->slug]) }}" rel="nofollow" class="{{ $more }}">{{ __('tree.add') }}</a>
                @endif
                <a href="{{ $tree->url('memorials.family', ['person' => $chosen->slug]) }}" class="{{ $more }}">{{ __('tree.close_only') }}</a>
            </div>
            {{-- Shut while the strip stays at the bottom of a phone, so that it hides little of the tree. --}}
            @include('tree.invitations', ['isOpen' => $bracket->list !== null])
        </section>
        <p class="text-center text-meta leading-[1.6] text-muted">{{ __('tree.not_legal') }}</p>
    </div>
</x-layouts.app>
