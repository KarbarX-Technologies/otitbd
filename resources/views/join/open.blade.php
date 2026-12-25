@php
    use App\Actions\JoinTrees;

    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $outline = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid px-6 text-center text-ui font-medium text-sage hover:bg-sage-tint';
    $select = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink';
    $label = 'text-label font-medium text-ink';
    $row = 'flex min-h-12 cursor-pointer items-center gap-3 rounded-field border border-field bg-surface-raised px-3.5 py-2 text-ui text-ink has-checked:border-sage has-checked:bg-sage-tint has-focus-visible:outline-2 has-focus-visible:outline-gold';
@endphp
{{-- The title is what WhatsApp shows as a preview, so it names nobody. --}}
<x-layouts.app :title="__('join.title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[25px] leading-normal font-medium text-ink md:text-4xl">{{ __('join.title') }}</h1>
                <p class="leading-[1.7]">{{ __($isLiving ? 'join.from_living' : 'join.from', ['name' => $sender]) }}</p>
            </div>

            @if ($person)
                <x-join.entry :person="$person" :caption="__('join.in_theirs')" />
            @endif

            <div class="glass sheet flex flex-col gap-5">
                @guest
                    <p class="leading-[1.7]">{{ __('join.guest') }}</p>
                    <a href="{{ route('login') }}" class="{{ $main }}">{{ __('join.sign_in') }}</a>
                    <a href="{{ route('register') }}" class="{{ $outline }}">{{ __('family.join_register') }}</a>
                @elseif ($isSender)
                    <p class="leading-[1.7]">{{ __('join.own_link') }}</p>
                @elseif ($pages->isEmpty())
                    <p class="leading-[1.7]">{{ __('join.no_tree') }}</p>
                    <a href="{{ route('my.family') }}" class="{{ $main }}">{{ __('tree.menu') }}</a>
                @elseif ($page === null)
                    <form method="GET" action="{{ route('trees.join', $token) }}" class="flex flex-col gap-3">
                        <label for="join-page" class="{{ $label }}">{{ __('join.which_page') }}</label>
                        <select id="join-page" name="page" class="{{ $select }}">
                            @foreach ($pages as $option)
                                <option value="{{ $option->slug }}">{{ $option->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="{{ $main }}">{{ __('join.next') }}</button>
                    </form>
                @elseif ($people->isEmpty())
                    <p class="leading-[1.7]">{{ __($isLiving ? 'join.not_in_tree_living' : 'join.not_in_tree', ['page' => $page->name]) }}</p>
                    <a href="{{ route('memorials.family.tree', $page) }}" class="{{ $main }}">{{ __('tree.section_open') }}</a>
                @elseif ($chosen === null)
                    <form method="GET" action="{{ route('trees.join', $token) }}" class="flex flex-col gap-3">
                        <input type="hidden" name="page" value="{{ $page->slug }}">
                        <label for="join-person" class="{{ $label }}">{{ __($isLiving ? 'join.is_it_you' : 'join.who') }}</label>
                        <select id="join-person" name="person" class="{{ $select }}">
                            @foreach ($people as $option)
                                @php($facts = $option->facts())
                                <option value="{{ $option->slug }}">{{ $facts->name }}@if ($facts->birth_year || $facts->death_year) (@digits(($facts->birth_year ?? '?').' – '.($facts->is_living ? '' : ($facts->death_year ?? '?'))))@endif</option>
                            @endforeach
                        </select>
                        <p class="text-meta leading-[1.6] text-muted">{{ __($isLiving ? 'join.is_it_you_note' : 'join.who_note') }}</p>
                        <button type="submit" class="{{ $main }}">{{ __($isLiving ? 'tree.claim' : 'join.next') }}</button>
                    </form>
                @else
                    <x-join.entry :person="$chosen" :caption="__('join.in_yours')" plain />
                    <form method="POST" action="{{ route('trees.choose', $token) }}" class="flex flex-col gap-5">
                        @csrf
                        <input type="hidden" name="person" value="{{ $chosen->slug }}">
                        @foreach ($questions as $question)
                            <fieldset class="flex min-w-0 flex-col gap-2">
                                {{-- The one asked about may be living: then they are the reader, and are not named. --}}
                                <legend class="{{ $label }} mb-2 leading-[1.7]">{{ __('join.same_'.$question['kind'], ['of' => $question['of']->isAlive() ? __('join.yourself') : App\Support\Kinship::possessive($question['of']->facts()->name), 'name' => $question['who']->facts()->name]) }}
                                    <x-life-years :memorial="$question['who']->facts()" class="text-muted before:content-['·_']" /></legend>
                                @foreach ($question['choices'] as $choice)
                                    <label class="{{ $row }}"><input type="radio" name="same[{{ $question['who']->slug }}]" value="{{ $choice->slug }}" class="size-5 shrink-0 accent-sage" @checked($question['answer'] === $choice->slug) required>
                                        <span>{{ __('join.yes_same', ['name' => $choice->facts()->name]) }} <x-life-years :memorial="$choice->facts()" class="text-muted before:content-['·_']" /></span></label>
                                @endforeach
                                <label class="{{ $row }}"><input type="radio" name="same[{{ $question['who']->slug }}]" value="{{ JoinTrees::SOMEONE_ELSE }}" class="size-5 shrink-0 accent-sage" @checked($question['answer'] === JoinTrees::SOMEONE_ELSE)>{{ __('join.someone_else') }}</label>
                            </fieldset>
                        @endforeach
                        @error('join') <p role="alert" class="text-meta leading-[1.6] text-gold">{{ $message }}</p> @enderror
                        <ul class="flex list-disc flex-col gap-2 rounded-card bg-sage-tint p-4 pl-9 text-meta leading-[1.7]">
                            @foreach (__($isLiving ? 'join.facts_living' : 'join.facts') as $fact)
                                <li>{{ $fact }}</li>
                            @endforeach
                        </ul>
                        <button type="submit" class="{{ $main }}">{{ __($isLiving ? 'join.yes_me' : 'join.yes_person') }}</button>
                        <a href="{{ route('trees.join', [$token, 'page' => $page->slug]) }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('join.choose_again') }}</a>
                    </form>
                @endguest
            </div>
        </div>
    </div>
</x-layouts.app>
