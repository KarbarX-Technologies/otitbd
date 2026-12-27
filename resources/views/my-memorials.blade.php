<x-layouts.app :title="__('editor.mine')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-190 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-2">
                <h1 class="font-serif text-[28px] leading-normal font-medium text-ink md:text-4xl">{{ __('editor.mine') }}</h1>
                <p class="max-w-[60ch] leading-[1.7]">{{ __('editor.mine_intro') }}</p>
            </div>

            @if (session('status'))
                <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ session('status') }}</p>
            @endif

            @if ($needsPassword)
                <p class="rounded-card bg-sage-tint p-4 leading-[1.7]">{{ __('account.password_nudge') }}
                    <a href="{{ route('account.edit') }}#password" class="inline-flex min-h-11 items-center font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('account.password_nudge_link') }}</a>
                </p>
            @endif

            @foreach ($moved as $change)
                <p class="rounded-card bg-sage-tint p-4 leading-[1.7]">{{ __('family.moved', ['name' => $change->memorial->name]) }}</p>
            @endforeach
            @foreach ($declined as $change)
                <p class="rounded-card bg-sage-tint p-4 leading-[1.7]">{{ __('family.ask_declined', ['name' => $change->memorial->name]) }}</p>
            @endforeach

            @foreach ($offers as $offer)
                <section class="glass sheet flex flex-col gap-3" aria-labelledby="offer-{{ $offer->id }}">
                    <h2 id="offer-{{ $offer->id }}" class="font-serif text-xl font-medium text-ink">{{ $offer->memorial->name }}</h2>
                    <x-life-years :memorial="$offer->memorial" class="text-meta text-muted" />
                    <p class="leading-[1.7]">{{ __('family.offer', ['from' => $offer->from?->name ?: __('family.someone')]) }}</p>
                    <form method="POST" action="{{ route('offers.accept', $offer) }}">@csrf
                        <button type="submit" class="inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark">{{ __('family.offer_accept') }}</button>
                    </form>
                    <form method="POST" action="{{ route('offers.decline', $offer) }}">@csrf
                        <button type="submit" class="inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid px-6 text-ui font-medium text-sage hover:bg-sage-tint">{{ __('family.offer_decline') }}</button>
                    </form>
                    <p class="text-center text-meta text-muted">{{ __('family.offer_days') }}</p>
                </section>
            @endforeach

            @foreach ($requests as $request)
                <section class="glass sheet flex flex-col gap-3" aria-labelledby="request-{{ $request->id }}">
                    <h2 id="request-{{ $request->id }}" class="font-serif text-xl font-medium text-ink">{{ $request->memorial->name }}</h2>
                    <p class="leading-[1.7]">{{ __('family.ask_owner', ['name' => $request->memorial->members->firstWhere('user_id', $request->to_user_id)?->label() ?? __('family.someone'), 'cause' => __('family.causes.'.$request->cause?->value)]) }}</p>
                    @if ($request->owner_answer)
                        <p class="text-meta text-ink">{{ __($request->owner_answer === \App\Models\MemorialTransfer::AGREES ? 'family.ask_you_agreed' : 'family.ask_you_objected') }}</p>
                    @endif
                    <form method="POST" action="{{ route('requests.answer', $request) }}" class="flex flex-wrap gap-2.5">@csrf
                        @if ($request->owner_answer !== \App\Models\MemorialTransfer::AGREES)
                            <button type="submit" name="answer" value="agrees" class="inline-flex min-h-12 grow basis-36 cursor-pointer items-center justify-center rounded-button border border-sage-mid px-4 text-ui font-medium text-sage hover:bg-sage-tint">{{ __('family.ask_agree') }}</button>
                        @endif
                        @if ($request->owner_answer !== \App\Models\MemorialTransfer::OBJECTS)
                            <button type="submit" name="answer" value="objects" class="inline-flex min-h-12 grow basis-36 cursor-pointer items-center justify-center rounded-button border border-sage-mid px-4 text-ui font-medium text-sage hover:bg-sage-tint">{{ __('family.ask_object') }}</button>
                        @endif
                    </form>
                </section>
            @endforeach

            @foreach ($joinings as $joining)
                <section class="glass sheet flex flex-col gap-3" aria-labelledby="joining-{{ $joining->id }}">
                    <h2 id="joining-{{ $joining->id }}" class="font-serif text-xl font-medium text-ink">{{ __('join.title') }}</h2>
                    <p class="leading-[1.7]">{{ __('join.waits', ['name' => $joining->person->name]) }}</p>
                    <a href="{{ route('joinings.show', $joining) }}" class="inline-flex min-h-13 w-full items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised">{{ __('join.see') }}</a>
                </section>
            @endforeach

            @foreach ($relativeAsks as $question)
                <section class="glass sheet flex flex-col gap-3" aria-labelledby="relative-{{ $question->id }}">
                    <h2 id="relative-{{ $question->id }}" class="font-serif text-xl font-medium text-ink">{{ __('find.asks_title') }}</h2>
                    <p class="leading-[1.7] wrap-anywhere">{{ __('find.asks', ['name' => $question->asker->nameForRelatives(), 'phone' => \App\Support\Numerals::localize($question->asker->phone === null ? '' : \App\Support\Phone::local($question->asker->phone), app()->getLocale())]) }}</p>
                    <p class="text-meta leading-[1.6]">{{ __('find.asks_note') }}</p>
                    <form method="POST" action="{{ route('find.asks.answer', $question->id) }}" class="flex flex-col gap-2.5">@csrf
                        <button type="submit" name="answer" value="yes" class="inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark">{{ __('find.yes') }}</button>
                        <button type="submit" name="answer" value="no" class="inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid px-6 text-ui font-medium text-sage hover:bg-sage-tint">{{ __('find.no') }}</button>
                        <button type="submit" name="answer" value="never" class="inline-flex min-h-11 cursor-pointer items-center justify-center text-meta text-muted underline underline-offset-4 hover:text-ink">{{ __('find.never') }}</button>
                    </form>
                </section>
            @endforeach

            @includeWhen(config('features.family_tree'), 'find.form')

            {{-- What someone can do here; each row is one link. --}}
            @php
                $actions = [
                    ...(config('features.family_tree') ? [
                        [route('my.family'), __('tree.menu'), __('tree.menu_text')],
                        [route('occasions.index'), __('occasions.menu'), __('occasions.intro')],
                    ] : []),
                    [route('memorials.create'), __('editor.new'), __('editor.new_text')],
                    ...($hasOwnPage ? [] : [[route('memorials.create-own'), __('editor.own_new'), __('editor.own_new_text')]]),
                ];
            @endphp
            <ul class="glass sheet flex flex-col divide-y divide-line">
                @foreach ($actions as [$address, $label, $text])
                    <li>
                        <a href="{{ $address }}" class="group flex min-h-16 items-center justify-between gap-4 py-3">
                            <span class="flex min-w-0 flex-col">
                                <span class="font-serif text-lg font-medium text-ink group-hover:text-sage">{{ $label }}</span>
                                <span class="text-meta leading-[1.6] text-muted">{{ $text }}</span>
                            </span>
                            <x-icon name="chevron-right" class="size-5 shrink-0 text-sage" />
                        </a>
                    </li>
                @endforeach
            </ul>

            @if ($heirOf->isNotEmpty())
                <div class="flex flex-col gap-2 rounded-card border border-sage-mid bg-sage-tint p-5">
                    <p class="font-medium text-ink">{{ __('heirs.report.named_box') }}</p>
                    <p class="leading-[1.7]">{{ $heirOf->join('، ') }}</p>
                    <a href="{{ route('my.heir') }}" class="self-start text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('heirs.report.named_link') }}</a>
                </div>
            @endif

            @if ($memorials->isEmpty())
                <p class="rounded-card border border-line bg-surface p-5 leading-[1.7]">{{ __('editor.mine_empty') }}</p>
            @else
                <ul class="glass sheet flex flex-col divide-y divide-line">
                    @foreach ($memorials as $memorial)
                        <li class="flex flex-col gap-2 py-4 md:flex-row md:items-center md:justify-between md:gap-6">
                            <div class="flex min-w-0 flex-col gap-0.5">
                                <span class="font-serif text-lg font-medium text-ink">{{ $memorial->name }}</span>
                                <span class="flex flex-wrap items-center gap-x-3 text-meta text-muted">
                                    <x-life-years :memorial="$memorial" />
                                    <span>{{ __('admin.memorial.visibility_short.'.$memorial->visibility->value) }}</span>
                                    @if ($memorial->isOwnPageWhileAlive())
                                        <span class="rounded-full bg-gold-tint px-2 py-0.5 text-label whitespace-nowrap text-gold">{{ __('editor.own_badge') }}</span>
                                        <a href="{{ route('my.heir') }}" class="text-muted underline underline-offset-4 hover:text-ink">{{ __('heirs.report.own_link') }}</a>
                                    @endif
                                    @if ($memorial->pending_messages_count > 0)
                                        <a href="{{ route('memorials.edit', $memorial) }}#moderation-heading" class="font-medium text-gold underline underline-offset-4">@digits(trans_choice('messages.waiting', $memorial->pending_messages_count, ['count' => $memorial->pending_messages_count]))</a>
                                    @endif
                                    @if ($memorial->pending_members_count > 0)
                                        <a href="{{ route('memorials.members', $memorial) }}" class="font-medium text-gold underline underline-offset-4">@digits(trans_choice('family.waiting_people', $memorial->pending_members_count, ['count' => $memorial->pending_members_count]))</a>
                                    @endif
                                    @if (($items = $memorial->waiting_media_count + $memorial->waiting_stories_count) > 0)
                                        <a href="{{ route('memorials.approve', $memorial) }}" class="font-medium text-gold underline underline-offset-4">@digits(trans_choice('family.waiting_items', $items, ['count' => $items]))</a>
                                    @endif
                                </span>
                                @if ($stage = $memorial->fundingStage())
                                    <p class="text-meta leading-[1.6]">@digits(__('memorial.funding_owner.'.$stage->value, ['year' => $memorial->funded_until]))
                                        <a href="{{ route('contribute', ['m' => $memorial]) }}" class="font-medium text-gold underline underline-offset-4">{{ __('memorial.contribute') }}</a>
                                    </p>
                                @endif
                            </div>
                            <div class="flex shrink-0 gap-5">
                                @if (config('features.family_tree') && $memorial->notable_field === null)
                                    <a href="{{ route('memorials.family.tree', $memorial) }}" class="inline-flex min-h-11 items-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('tree.short') }}</a>
                                @endif
                                <a href="{{ route('memorials.show', $memorial) }}" class="inline-flex min-h-11 items-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('editor.view') }}</a>
                                <a href="{{ route('memorials.edit', $memorial) }}" class="inline-flex min-h-11 items-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('editor.edit_short') }}</a>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <x-admin.pager :paginator="$memorials" />
            @endif

            @if ($joined->isNotEmpty())
                <section class="glass sheet flex flex-col gap-2" aria-labelledby="joined-heading">
                    <h2 id="joined-heading" class="font-serif text-xl font-medium text-ink">{{ __('family.joined_heading') }}</h2>
                    <ul class="flex flex-col divide-y divide-line">
                        @foreach ($joined as $member)
                            <li class="flex items-center justify-between gap-4 py-3">
                                <span class="flex min-w-0 flex-col">
                                    <span class="font-serif text-lg font-medium text-ink">{{ $member->memorial->name }}</span>
                                    @if ($member->relation)
                                        <span class="text-meta text-muted">{{ __('family.you_are', ['relation' => $member->relation]) }}</span>
                                    @endif
                                </span>
                                <div class="flex shrink-0 gap-5">
                                    @if (config('features.family_tree') && $member->memorial->owner_id !== null)
                                        <a href="{{ route('memorials.family.tree', $member->memorial) }}" class="inline-flex min-h-11 items-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('tree.short') }}</a>
                                    @endif
                                    @unless ($member->memorial->isOwnPageWhileAlive())
                                        <a href="{{ route('memorials.show', $member->memorial) }}" class="inline-flex min-h-11 items-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('editor.view') }}</a>
                                    @endunless
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <div class="flex flex-wrap items-center gap-x-6 gap-y-3 border-t border-line pt-6">
                <a href="{{ route('account.edit') }}" class="inline-flex min-h-11 items-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('account.link') }}</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-full border border-sage-mid px-5.5 text-meta font-medium hover:border-sage">{{ __('auth.logout') }}</button>
                </form>
            </div>
        </div>
    </div>
</x-layouts.app>
