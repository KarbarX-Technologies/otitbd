@php
    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised disabled:cursor-wait disabled:opacity-70';
    $outline = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid px-6 text-ui font-medium text-sage hover:bg-sage-tint';
    $quiet = 'inline-flex min-h-11 cursor-pointer items-center self-center text-ui text-sage underline underline-offset-4';
    $error = 'text-meta leading-[1.6] text-gold';
    $h1 = 'text-center font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl';
@endphp
<div class="flex flex-col gap-6">
    @if ($offer)
        @php($message = __('family.hand_message', ['name' => $memorial->name, 'url' => route('my.memorials')]))
        <div class="flex flex-col gap-1 text-center">
            <h1 class="{{ $h1 }}">@digits(__('family.hand_waiting', ['name' => $targetName]))</h1>
            <p class="leading-[1.7]">{{ __('family.hand_still_yours') }}</p>
        </div>
        <div class="glass sheet flex flex-col gap-4">
            <p class="leading-[1.7]">{{ __('family.hand_tell') }}</p>
            <a href="https://wa.me/{{ $offer->to_phone ? ltrim($offer->to_phone, '+') : '' }}?text={{ rawurlencode($message) }}" target="_blank" rel="noopener noreferrer" class="{{ $main }}">{{ __('family.wait_tell') }}</a>
        </div>
        <div class="glass sheet flex flex-col gap-4">
            <p class="leading-[1.7]">{{ __('family.hand_expires') }}</p>
            <button type="button" wire:click="cancel" class="{{ $outline }}">{{ __('family.hand_cancel') }}</button>
        </div>
    @elseif ($confirming)
        <div class="flex flex-col gap-1 text-center">
            <h1 class="{{ $h1 }}">@digits(__('family.hand_confirm', ['name' => $targetName]))</h1>
            <p class="leading-[1.7]">{{ __('family.join_page', ['name' => $memorial->name]) }}</p>
        </div>
        <div class="glass sheet flex flex-col gap-5">
            @foreach (['hand_changes', 'hand_stays'] as $part)
                <section class="flex flex-col gap-2">
                    <h2 class="font-serif text-xl font-medium text-ink">{{ __("family.$part") }}</h2>
                    <ul class="flex list-disc flex-col gap-2 pl-5 leading-[1.7]">
                        @foreach (__("family.{$part}_list") as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
        <p class="rounded-card bg-sage-tint p-4 leading-[1.7]">{{ __('family.hand_until') }}</p>
        <button type="button" wire:click="send" wire:loading.attr="disabled" class="{{ $main }}">@digits(__('family.hand_send', ['name' => $targetName]))</button>
        <button type="button" wire:click="back" class="{{ $quiet }}">{{ __('family.back') }}</button>
    @else
        <div class="flex flex-col gap-1 text-center">
            <h1 class="{{ $h1 }}">{{ __('family.hand_who') }}</h1>
            <p class="leading-[1.7]">{{ $memorial->name }} <x-life-years :memorial="$memorial" class="before:content-['·_']" /></p>
        </div>
        <form wire:submit="next" novalidate class="flex flex-col gap-5">
            <fieldset class="glass sheet flex min-w-0 flex-col">
                <legend class="sr-only">{{ __('family.hand_who') }}</legend>
                @foreach ($members as $member)
                    <label class="flex min-h-16 cursor-pointer items-center justify-between gap-4 border-b border-line">
                        <span class="flex min-w-0 items-center gap-3">
                            <x-initial :name="$member->label()" />
                            <span class="flex min-w-0 flex-col">
                                <span class="font-serif text-lg font-medium text-ink">{{ $member->label() }}</span>
                                <span class="text-meta text-muted">{{ $member->relation }}</span>
                            </span>
                        </span>
                        <input type="radio" wire:model="choice" value="{{ $member->user_id }}" class="size-6 shrink-0 accent-sage">
                    </label>
                @endforeach
                <label class="flex min-h-14 cursor-pointer items-center justify-between gap-4 text-ui font-medium text-ink">
                    {{ __('family.hand_other') }}
                    <input type="radio" wire:model="choice" value="phone" class="size-6 shrink-0 accent-sage">
                </label>
                <label for="hand-phone" class="text-label font-medium text-ink">{{ __('family.hand_phone') }}</label>
                <input id="hand-phone" type="tel" inputmode="tel" autocomplete="off" wire:model="phone" x-on:input="$wire.choice = 'phone'" placeholder="@digits('01XXXXXXXXX')"
                    class="mt-2 h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink aria-invalid:border-gold"
                    @error('phone') aria-invalid="true" aria-describedby="hand-phone-error" @enderror>
                @error('phone') <p id="hand-phone-error" class="mt-2 {{ $error }}">@digits($message)</p> @enderror
                @error('choice') <p role="alert" class="mt-2 {{ $error }}">{{ $message }}</p> @enderror
            </fieldset>
            <button type="submit" class="{{ $main }}">{{ __('family.hand_next') }}</button>
        </form>
        <a href="{{ route('memorials.edit', $memorial) }}" class="{{ $quiet }}">{{ __('family.back') }}</a>
    @endif
</div>
