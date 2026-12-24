@php
    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $outline = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid px-6 text-center text-ui font-medium text-sage hover:bg-sage-tint';
    $quiet = 'inline-flex min-h-11 cursor-pointer items-center text-ui text-muted underline underline-offset-4 hover:text-ink';
    $h2 = 'font-serif text-xl font-medium text-ink';
@endphp
<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-1 text-center">
        <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __($inviteUrl ? 'family.invite' : ($treeOnly ? 'family.tree_title' : 'family.title')) }}</h1>
        <p class="leading-[1.7]">{{ $memorial->name }} <x-life-years :memorial="$memorial" class="before:content-['·_']" /></p>
    </div>

    @if ($inviteUrl)
        @php($text = __($treeOnly ? 'family.tree_invite_message' : 'family.invite_message', ['name' => $memorial->name]))
        <div class="glass sheet flex flex-col gap-4">
            <p class="text-label font-medium text-ink">{{ __('family.invite_preview') }}</p>
            <p class="rounded-card bg-sage-tint p-4 leading-[1.7] break-words">{{ $text }}<br><span class="text-sage">{{ $inviteUrl }}</span></p>
            <a href="https://wa.me/?text={{ rawurlencode($text.' '.$inviteUrl) }}" target="_blank" rel="noopener noreferrer" class="{{ $main }}">{{ __('family.invite_send') }}</a>
            <button type="button" x-data="{ copied: false }" x-on:click="navigator.clipboard.writeText({{ Js::from($inviteUrl) }}).then(() => copied = true)" class="{{ $outline }}">
                <span x-show="!copied">{{ __('family.invite_copy') }}</span><span x-show="copied" x-cloak role="status">{{ __('family.invite_copied') }}</span>
            </button>
        </div>
        <div class="glass sheet">
            <ul class="flex list-disc flex-col gap-2 pl-5 leading-[1.7]">
                @foreach (__($treeOnly ? 'family.tree_invite_facts' : 'family.invite_facts') as $fact)
                    <li>{{ $fact }}</li>
                @endforeach
            </ul>
        </div>
        <button type="button" wire:click="closeInvite" class="{{ $quiet }} self-center">{{ __('family.back') }}</button>
    @else
        @if ($pending->isNotEmpty())
            <section class="glass sheet flex flex-col gap-4" aria-labelledby="waiting-heading">
                <h2 id="waiting-heading" class="{{ $h2 }}">{{ __('family.waiting_heading') }}</h2>
                <ul class="flex flex-col gap-5">
                    @foreach ($pending as $person)
                        <li wire:key="pending-{{ $person->id }}" class="flex flex-col gap-2">
                            <span class="flex items-center gap-3">
                                <x-initial :name="$person->label()" />
                                <span class="flex min-w-0 flex-col">
                                    <span class="font-serif text-lg font-medium text-ink">{{ $person->label() }}</span>
                                    <span class="text-meta text-muted">{{ $person->relation }}@if ($person->user->phone) · @digits(__('family.phone_ends', ['digits' => substr($person->user->phone, -3)]))@endif</span>
                                </span>
                            </span>
                            <p class="leading-[1.7]">{{ $person->inviter ? __('family.invited_by', ['name' => $names[$person->invited_by] ?? ($person->inviter->name ?: __('family.someone'))]) : __('family.asked') }}</p>
                            <div class="grid grid-cols-2 gap-2.5">
                                <button type="button" wire:click="confirm({{ $person->id }})" class="{{ $main }}">{{ __('family.yes_them') }}</button>
                                <button type="button" wire:click="decline({{ $person->id }})" class="{{ $outline }}">{{ __('family.no') }}</button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="glass sheet flex flex-col gap-2" aria-labelledby="members-heading">
            <h2 id="members-heading" class="{{ $h2 }}">{{ __('family.members_heading') }}</h2>
            <ul class="flex flex-col divide-y divide-line">
                @if ($owner)
                    <li class="flex min-h-16 items-center justify-between gap-4 py-2">
                        <span class="flex min-w-0 items-center gap-3">
                            <x-initial :name="$owner->name ?: __('family.someone')" />
                            <span class="flex min-w-0 flex-col">
                                <span class="font-serif text-lg font-medium text-ink">{{ $owner->name ?: __('family.someone') }}</span>
                                <span class="text-meta text-muted">{{ __($treeOnly ? 'family.tree_looks_after' : 'family.looks_after') }}</span>
                            </span>
                        </span>
                        @if ($isOwner)<span class="rounded-full bg-sage-tint px-3 py-0.5 text-label font-medium text-ink">{{ __('family.you') }}</span>@endif
                    </li>
                @endif
                @foreach ($active as $member)
                    <li wire:key="member-{{ $member->id }}" class="flex min-h-16 items-center justify-between gap-4 py-2">
                        <span class="flex min-w-0 items-center gap-3">
                            <x-initial :name="$member->label()" />
                            <span class="flex min-w-0 flex-col">
                                <span class="font-serif text-lg font-medium text-ink">{{ $member->label() }}</span>
                                <span class="text-meta text-muted">{{ $member->relation }}</span>
                            </span>
                        </span>
                        @if ($member->user_id === $user->id)
                            <span class="rounded-full bg-sage-tint px-3 py-0.5 text-label font-medium text-ink">{{ __('family.you') }}</span>
                        @elseif ($isOwner)
                            <button type="button" wire:click="remove({{ $member->id }})" wire:confirm="{{ __($treeOnly ? 'family.tree_remove_confirm' : 'family.remove_confirm') }}" class="{{ $quiet }} shrink-0">{{ __('family.remove') }}<span class="sr-only"> {{ $member->label() }}</span></button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>

        @can('invite', $memorial)
            @if ($treeOnly && $isOwner)
                <p class="rounded-card bg-sage-tint p-4 leading-[1.7]">{{ __('family.tree_note') }}</p>
            @endif
            <button type="button" wire:click="invite" class="{{ $main }}">{{ __('family.invite') }}</button>
            @error('invite') <p role="alert" class="text-meta text-gold">{{ $message }}</p> @enderror
        @endcan
        @can('transfer', $memorial)
            <a href="{{ route('memorials.hand-over', $memorial) }}" class="{{ $outline }}">{{ __('family.hand_title') }}</a>
        @endcan
        @can('requestPage', $memorial)
            <a href="{{ route('memorials.ask', $memorial) }}" class="{{ $quiet }} self-center">{{ __('family.ask_title') }}</a>
        @endcan
        @unless ($isOwner)
            <details class="flex flex-col text-center">
                <summary class="{{ $quiet }} justify-center">{{ __('family.leave') }}</summary>
                <div class="glass sheet mt-3 flex flex-col gap-3">
                    @if ($treeOnly)
                        <p class="leading-[1.7]">{{ __('family.tree_leave') }}</p>
                        <button type="button" wire:click="leave(false)" class="{{ $outline }}">{{ __('family.leave') }}</button>
                    @else
                        <p class="leading-[1.7]">{{ __('family.leave_question') }}</p>
                        <button type="button" wire:click="leave(false)" class="{{ $outline }}">{{ __('family.leave_keep') }}</button>
                        <button type="button" wire:click="leave(true)" wire:confirm="{{ __('family.leave_take_confirm') }}" class="{{ $outline }}">{{ __('family.leave_take') }}</button>
                    @endif
                </div>
            </details>
        @endunless
        <a href="{{ route($treeOnly ? 'memorials.family' : 'memorials.show', $memorial) }}" class="{{ $quiet }} self-center">{{ __('family.back') }}</a>
    @endif
</div>
