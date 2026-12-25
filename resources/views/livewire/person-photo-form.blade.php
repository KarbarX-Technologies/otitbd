<section class="flex flex-col gap-3 border-t border-line pt-4" aria-labelledby="photo-heading" @if ($busy) wire:poll.3s @endif>
    <h2 id="photo-heading" class="font-medium text-ink">{{ __('tree.photo') }}</h2>
    @if ($busy)
        <p role="status" class="text-meta leading-[1.6] text-muted">{{ __('media.processing') }}</p>
    @elseif ($mayAdd && $offered)
        @if ($startsPage)
            <p class="text-meta leading-[1.6] text-ink">{{ __('tree.photo_page_warning') }}</p>
        @endif
        <div x-data="mediaUpload({{ Js::from(['failed' => __('media.send_failed'), 'sending' => __('media.sending')]) }})" class="flex flex-col gap-2">
            <label class="inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid bg-surface-raised px-6 text-center text-ui font-medium text-sage hover:bg-sage-tint focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-gold">
                {{ __($photo ? 'tree.photo_change' : 'tree.photo_add') }}
                <input type="file" accept="image/*" class="sr-only" x-on:change="pick($event)">
            </label>
            <div aria-live="polite" class="text-meta leading-[1.6]">
                <template x-for="item in items.slice(-1)" :key="item.key">
                    <p :class="item.error ? 'text-gold' : 'text-muted'" x-text="item.error || text.sending + ' ' + item.percent + '%'"></p>
                </template>
                @if ($error)
                    <p x-show="items.length === 0" class="text-gold">{{ __('media.error.'.$error) }}</p>
                @endif
            </div>
        </div>
        <p class="text-meta leading-[1.6] text-muted">{{ __($startsPage ? 'tree.photo_page_note' : 'tree.photo_note') }}</p>
    @elseif ($mayAdd)
        <p class="text-meta leading-[1.6] text-muted">{{ __('media.unavailable') }}</p>
    @endif
    @if ($photo && $mayRemove && ! $busy)
        <button type="button" wire:click="remove({{ $photo->id }})" wire:confirm="{{ __('tree.photo_remove_confirm') }}" class="inline-flex min-h-11 cursor-pointer items-center self-start text-ui text-muted underline underline-offset-4 hover:text-ink">{{ __('tree.photo_remove') }}</button>
    @endif
</section>
