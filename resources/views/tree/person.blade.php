@php
    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $outline = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid bg-surface-raised px-6 text-center text-ui font-medium text-sage hover:bg-sage-tint';
    $quiet = 'inline-flex min-h-11 cursor-pointer items-center text-ui text-muted underline underline-offset-4 hover:text-ink';
    $row = 'flex min-h-14 items-center justify-between gap-3 border-t border-line py-2 font-medium text-ink first:border-t-0';
    $shown = $tree->shown($person);
    $isMe = $person->user_id === auth()->id();
@endphp
<x-layouts.app :title="$shown->name" :noindex="true" mood="still">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="kin flex w-full max-w-130 min-w-0 flex-col gap-6">
            @if (session('status'))
                <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ session('status') }}</p>
            @endif
            <div class="flex flex-col items-center gap-2 text-center">
                <span aria-hidden="true" @class(['kin-face', 'is-passed' => ! $words->isLiving($person)])><x-tree.badge :words="$words" :person="$person" /></span>
                <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ $shown->name }}</h1>
                <p class="leading-[1.7]">{{ $label }} <x-life-years :memorial="$shown" :class="$label === '' ? '' : 'before:content-[\'·_\']'" /></p>
            </div>

            @if (session('invite_url'))
                @php($treeOnly = $person->home->isOwnPageWhileAlive())
                @php($text = __($treeOnly ? 'family.tree_invite_message' : 'family.invite_message', ['name' => $person->home->name]))
                <div class="glass sheet flex flex-col gap-4">
                    <p class="rounded-card bg-sage-tint p-4 leading-[1.7] break-words">{{ $text }}<br><span class="text-sage">{{ session('invite_url') }}</span></p>
                    <a href="https://wa.me/?text={{ rawurlencode($text.' '.session('invite_url')) }}" target="_blank" rel="noopener noreferrer" class="{{ $main }}">{{ __('family.invite_send') }}</a>
                    <ul class="flex list-disc flex-col gap-2 pl-5 text-meta leading-[1.7]">
                        @foreach (__('family.invite_person_facts') as $fact)
                            <li>{{ $fact }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (session('join_url'))
                @php($text = __($person->isAlive() ? 'join.message_living' : 'join.message', ['name' => $shown->name]))
                <div class="glass sheet flex flex-col gap-4">
                    <p class="rounded-card bg-sage-tint p-4 leading-[1.7] break-words">{{ $text }}<br><span class="text-sage">{{ session('join_url') }}</span></p>
                    <a href="https://wa.me/?text={{ rawurlencode($text.' '.session('join_url')) }}" target="_blank" rel="noopener noreferrer" class="{{ $main }}">{{ __('family.invite_send') }}</a>
                    <ul class="flex list-disc flex-col gap-2 pl-5 text-meta leading-[1.7]">
                        @foreach (__($person->isAlive() ? 'join.link_facts_living' : 'join.link_facts') as $fact)
                            <li>@digits($fact)</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="glass sheet flex flex-col gap-4">
                @if ($pageUrl = $tree->pageUrl($person))
                    <a href="{{ $pageUrl }}" class="{{ $main }}">{{ __('tree.open_page') }}</a>
                @endif
                @can('makePage', $person)
                    <p class="leading-[1.7]">{{ __('tree.no_page') }}</p>
                    <a href="{{ route('memorials.create', ['person' => $person->slug]) }}" class="{{ $main }}">{{ __('tree.make_page') }}</a>
                @endcan
                @can('claim', $person)
                    <form id="claim" method="POST" action="{{ route('people.claim', $person) }}">@csrf<button type="submit" class="{{ $main }}">{{ __('tree.claim') }}</button></form>
                @endcan
                @can('invite', $person)
                    <form method="POST" action="{{ route('people.invite', $person) }}" class="flex flex-col gap-2">
                        @csrf
                        <button type="submit" class="{{ $outline }}">{{ __('tree.invite') }}</button>
                        <p class="text-meta leading-[1.6] text-muted">{{ __('tree.invite_note') }}</p>
                        @error('invite') <p role="alert" class="text-meta text-gold">{{ $message }}</p> @enderror
                    </form>
                @endcan
                @if ($person->user_id !== null && ! $isMe)
                    <p class="leading-[1.7]">{{ __('tree.claimed') }}</p>
                @endif
                @can('unclaim', $person)
                    <form method="POST" action="{{ route('people.unclaim', $person) }}">@csrf @method('DELETE')<button type="submit" class="{{ $quiet }}">{{ __($isMe ? 'tree.unclaim' : 'tree.unclaim_owner') }}</button></form>
                @endcan

                <div class="flex flex-col">
                    @if ($tree->isFamily())
                        <a href="{{ route('memorials.family.add', [$tree->page, 'to' => $person->slug]) }}" class="{{ $row }}">{{ __('tree.add') }}<x-icon name="chevron-right" class="size-5 text-sage" /></a>
                    @endif
                    @can('update', $person)
                        <a href="{{ route('people.edit', $person) }}" class="{{ $row }}">{{ __('tree.edit') }}<x-icon name="chevron-right" class="size-5 text-sage" /></a>
                    @endcan
                    @can('changePhone', $person)
                        <a href="{{ route('people.phone', $person) }}" class="{{ $row }}">{{ __('tree.phone_title') }}<x-icon name="chevron-right" class="size-5 text-sage" /></a>
                    @endcan
                </div>
                @if (Gate::any(['changePhoto', 'makePage'], $person) || ($person->photo && Gate::allows('removePhoto', $person)))
                    <livewire:person-photo-form :person="$person" />
                @endif
                @if ($pages->isNotEmpty())
                    <form method="POST" action="{{ route('people.connect', $person) }}" class="flex flex-col gap-2 border-t border-line pt-4">
                        @csrf
                        <label for="connect-page" class="font-medium text-ink">{{ __('tree.connect') }}</label>
                        <select id="connect-page" name="page" class="h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink">
                            @foreach ($pages as $page)
                                <option value="{{ $page->slug }}">{{ $page->name }}</option>
                            @endforeach
                        </select>
                        @error('page') <p role="alert" class="text-meta text-gold">{{ $message }}</p> @enderror
                        <button type="submit" class="{{ $outline }}">{{ __('tree.connect_button') }}</button>
                    </form>
                @endif
                @if ($otherPages->isNotEmpty())
                    <div class="flex flex-col gap-1 border-t border-line pt-4">
                        <p class="font-medium text-ink">{{ __('tree.other_pages') }}</p>
                        @foreach ($otherPages as $link)
                            @php($other = $link->from_person_id === $person->id ? $link->to : $link->from)
                            <form method="POST" action="{{ route('people.unlink', [$person, $link]) }}" onsubmit="return confirm({{ Js::from(__('tree.unlink_confirm')) }})" class="flex items-center justify-between gap-3">
                                @csrf
                                @method('DELETE')
                                {{-- A page that has moved to someone else may be hidden from this owner now. --}}
                                <span>{{ $tree->people->has($other->id) ? $tree->shown($other)->name : __('tree.another_page') }}</span>
                                <button type="submit" class="{{ $quiet }}">{{ __('tree.unlink') }}</button>
                            </form>
                        @endforeach
                    </div>
                @endif
                @if ($joins->isNotEmpty())
                    <div class="flex flex-col gap-1 border-t border-line pt-4">
                        <p class="font-medium text-ink">{{ __('join.title') }}</p>
                        @foreach ($joins as $join)
                            @php($other = $join->other($person))
                            @php($isJoined = $join->status === App\Enums\JoinStatus::Joined)
                            <div class="flex items-center justify-between gap-3">
                                <span class="leading-[1.6]">{{ __('join.state_'.($join->status === App\Enums\JoinStatus::Chosen && $join->person_id !== $person->id ? 'answered' : $join->status->value), ['name' => $other?->home->owner?->name ?: __('family.someone')]) }}</span>
                                @can('decide', $join)
                                    <a href="{{ route('joinings.show', $join) }}" class="{{ $quiet }} shrink-0 whitespace-nowrap">{{ __('join.see') }}</a>
                                @else
                                    <form method="POST" action="{{ route('joinings.part', $join) }}" @if ($isJoined) onsubmit="return confirm({{ Js::from(__('join.part_confirm')) }})" @endif>
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="{{ $quiet }} shrink-0 whitespace-nowrap">{{ __($isJoined ? 'tree.unlink' : 'join.take_back') }}</button>
                                    </form>
                                @endcan
                            </div>
                        @endforeach
                    </div>
                @endif
                @can('joinTrees', $person)
                    <form method="POST" action="{{ route('people.join', $person) }}" class="flex flex-col gap-2 border-t border-line pt-4">
                        @csrf
                        <button type="submit" class="{{ $outline }}">{{ __('join.ask') }}</button>
                        <p class="text-meta leading-[1.6] text-muted">{{ __('join.ask_note') }}</p>
                        @error('join') <p role="alert" class="text-meta text-gold">{{ $message }}</p> @enderror
                    </form>
                @endcan
            </div>

            @can('remove', $person)
                @php($warning = ($keepsPlace ? __('tree.remove_keeps_place') : __('tree.remove_confirm', ['count' => App\Support\Numerals::localize($linkCount, app()->getLocale())])).($person->memorial_id ? ' '.__('tree.remove_page') : ''))
                @if ($keepsPlace)
                    <p class="text-center text-meta leading-[1.6] text-muted">{{ __('tree.remove_keeps_place') }}</p>
                @endif
                <form method="POST" action="{{ route('people.destroy', $person) }}" onsubmit="return confirm({{ Js::from($warning) }})" class="flex flex-col items-center gap-1">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="{{ $quiet }}">{{ __($isMe ? 'tree.remove_me' : 'tree.remove') }}</button>
                </form>
            @endcan
            @if ($tree->isFamily())
                <a href="{{ route('memorials.family', [$tree->page, 'person' => $person->slug]) }}" class="{{ $outline }}">{{ __('tree.back') }}</a>
            @endif
        </div>
    </div>
</x-layouts.app>
