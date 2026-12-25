@php
    use App\Enums\KinWords;
    use App\Enums\Relation;
    use App\Support\Kinship;

    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $outline = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid bg-surface-raised px-6 text-center text-ui font-medium text-sage hover:bg-sage-tint';
    $name = $tree->shown($middle)->name;
    $title = __('tree.title', ['of' => Kinship::possessive($name)]);
    $parents = $tree->parentsOf($middle);
    $siblings = $tree->siblingsOf($middle);
    $partners = $tree->partnersOf($middle);
    $children = $tree->childrenOf($middle);
    /* Each partner with their own children, then children whose other parent is not known. */
    $rows = $partners->map(fn ($partner) => [$partner, $children->filter(fn ($child) => $tree->parentsOf($child)->contains('id', $partner->id))]);
    $rest = $children->filter(fn ($child) => $tree->parentsOf($child)->count() < 2);
    if ($rows->isEmpty() || $rest->isNotEmpty()) {
        $rows->push([null, $rest]);
    }
    $isAlone = ! $tree->hasRelatives();
@endphp
<x-layouts.app :title="$title" :noindex="true" mood="calm">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="kin flex w-full max-w-130 min-w-0 flex-col gap-6">
            @if (session('status'))
                <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ session('status') }}</p>
            @endif
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ $title }}</h1>
                <p class="leading-[1.7]">{{ __($isAlone ? 'tree.first_hint' : 'tree.hint') }}</p>
            </div>

            @if ($asksWords)
                <form method="POST" action="{{ route('kin-words') }}" class="glass sheet flex flex-col gap-3">
                    @csrf
                    <p class="font-medium text-ink">{{ __('tree.words_question') }}</p>
                    @foreach (KinWords::cases() as $set)
                        <button type="submit" name="kin_words" value="{{ $set->value }}" class="{{ $outline }}">{{ __('tree.words.'.$set->value) }}</button>
                    @endforeach
                </form>
            @elseif ($asksSide)
                <form method="POST" action="{{ $tree->url('memorials.family.side') }}" class="glass sheet flex flex-col gap-3">
                    @csrf
                    <p class="font-medium text-ink">{{ __('tree.side_question') }}</p>
                    <button type="submit" name="yes" value="1" class="{{ $main }}">{{ __('tree.side_yes') }}</button>
                    <button type="submit" name="yes" value="0" class="{{ $outline }}">{{ __('tree.side_later') }}</button>
                </form>
            @endif

            <div class="flex flex-col">
                {{-- Parents --}}
                @if ($parents->isNotEmpty() || $canAdd)
                    <div class="kin-couple">
                        @foreach ($parents as $parent)
                            <x-tree.person :tree="$tree" :words="$words" :person="$parent" />
                        @endforeach
                        @if ($canAdd && $parents->count() < 2)
                            @foreach ([Relation::Father, Relation::Mother] as $place)
                                @if (! $parents->contains(fn ($parent) => $parent->gender === $place->gender(null) || $parent->gender === null))
                                    <x-tree.place :tree="$tree" :to="$middle" :as="$place" />
                                @endif
                            @endforeach
                        @endif
                    </div>
                    {{-- Down to the person: on the left when someone stands beside them. --}}
                    @php($down = $partners->isNotEmpty() || $canAdd ? 25 : 50)
                    <svg viewBox="0 0 100 34" preserveAspectRatio="none" aria-hidden="true" class="kin-lines kin-down"><path class="is-open" vector-effect="non-scaling-stroke" @if ($parents->isEmpty()) stroke-dasharray="2 7" @endif d="M50 0C50 17 {{ $down }} 17 {{ $down }} 34" /></svg>
                @endif

                {{-- The person, with each spouse and their children --}}
                @foreach ($rows as [$partner, $theirs])
                    <div @class(['kin-couple', 'mt-8' => ! $loop->first])>
                        @if ($loop->first)
                            <x-tree.person :tree="$tree" :words="$words" :person="$middle" middle />
                        @else
                            <p class="kin-row"><span class="kin-line">{{ $name }}</span></p>
                        @endif
                        @if ($partner)
                            <x-tree.person :tree="$tree" :words="$words" :person="$partner" />
                        @elseif ($canAdd && $partners->isEmpty())
                            <x-tree.place :tree="$tree" :to="$middle" :as="Relation::Spouse" />
                        @endif
                    </div>
                    @if ($theirs->isNotEmpty() || ($canAdd && $children->isEmpty() && $loop->last))
                        @php($across = min(3, max(1, $theirs->count())))
                        <svg viewBox="0 0 100 34" preserveAspectRatio="none" aria-hidden="true" class="kin-lines kin-down">
                            @for ($i = 0; $i < $across; $i++)
                                @php($at = round(100 / $across * ($i + 0.5), 2))
                                <path class="is-open" vector-effect="non-scaling-stroke" @if ($theirs->isEmpty()) stroke-dasharray="2 7" @endif d="M50 0C50 17 {{ $at }} 17 {{ $at }} 34" />
                            @endfor
                        </svg>
                        <div @class(['kin-children', 'is-one' => $across === 1]) style="grid-template-columns: repeat({{ $across }}, minmax(0, 1fr))">
                            @forelse ($theirs as $child)
                                <x-tree.person :tree="$tree" :words="$words" :person="$child" tile />
                            @empty
                                <x-tree.place :tree="$tree" :to="$middle" tile />
                            @endforelse
                        </div>
                    @endif
                @endforeach
            </div>
            @if ($canAdd && $children->isNotEmpty())
                <a href="{{ $tree->url('memorials.family.children', ['to' => $middle->slug]) }}" rel="nofollow" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('tree.children_open') }}</a>
            @endif

            @if ($siblings->isNotEmpty())
                <section aria-labelledby="siblings-heading" class="glass sheet flex flex-col gap-1">
                    <h2 id="siblings-heading" class="font-serif text-xl font-medium text-ink">{{ __('tree.siblings') }}</h2>
                    <ul>
                        @foreach ($siblings as $sibling)
                            <li>
                                <x-tree.person :tree="$tree" :words="$words" :person="$sibling" class="items-center" />
                            </li>
                        @endforeach
                    </ul>
                    @if ($sharedParent)
                        <a href="{{ $tree->url('memorials.family.children', ['to' => $sharedParent->slug]) }}" rel="nofollow" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('tree.siblings_open') }}</a>
                    @endif
                </section>
            @endif

            @if ($isAlone)
                <p class="text-center leading-[1.7]">{{ __('tree.first_note') }}</p>
            @endif
            <div class="flex flex-col gap-2.5">
                @if ($canAdd)
                    <a href="{{ $tree->url('memorials.family.add', ['to' => $middle->slug]) }}" rel="nofollow" class="{{ $main }}">{{ __('tree.add') }}</a>
                @endif
                @unless ($isAlone)
                    <a href="{{ $tree->url('memorials.family.tree', ['person' => $middle->slug]) }}" class="{{ $outline }}">{{ __('tree.whole') }}</a>
                    <a href="{{ $tree->url('memorials.family.both', ['person' => $middle->slug]) }}" class="{{ $outline }}">{{ __('tree.both') }}</a>
                @endunless
                @if ($tree->isFamily() && ! $isAlone)
                    <a href="{{ route('occasions.index') }}" class="{{ $outline }}">{{ __('occasions.title') }}</a>
                @endif
                @if ($tree->opensPage())
                    <a href="{{ $tree->url('memorials.show') }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ $tree->page->isOwnPageWhileAlive() ? __('editor.own_badge') : __('tree.to_page', ['name' => $tree->page->name]) }}</a>
                @endif
            </div>

            @if ($tree->isFamily())
                <a href="{{ route('find.index') }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('find.title') }}</a>
            @endif
            @include('tree.share')
            @if ($tree->isFamily() && $tree->viewer?->kin_words)
                <form method="POST" action="{{ route('kin-words') }}" class="self-center">
                    @csrf
                    @php($other = $tree->viewer->kin_words === KinWords::Dada ? KinWords::Thakurda : KinWords::Dada)
                    <button type="submit" name="kin_words" value="{{ $other->value }}" class="inline-flex min-h-11 cursor-pointer items-center text-meta text-muted underline underline-offset-4">{{ __('tree.words_change', ['words' => __('tree.words.'.$other->value)]) }}</button>
                </form>
            @endif
            <p class="text-center text-meta leading-[1.6] text-muted">{{ __('tree.not_legal') }}</p>
        </div>
    </div>
</x-layouts.app>
