<section class="flex flex-col gap-4 border-t border-line pt-8" aria-labelledby="own-story-heading">
    <h2 id="own-story-heading" class="font-serif text-2xl font-medium text-ink">{{ __('family.story_heading') }}</h2>
    <form wire:submit="save" novalidate class="flex flex-col gap-4">
        <div class="flex flex-col gap-2">
            <label for="own-story" class="text-label font-medium text-ink">{{ __('family.story_label') }}</label>
            <textarea id="own-story" rows="8" maxlength="{{ \App\Models\MemorialStory::MAX_LENGTH }}" wire:model="body"
                class="w-full rounded-field border border-field bg-surface-raised px-3.5 py-3 text-ui leading-[1.8] text-ink aria-invalid:border-gold"
                @error('body') aria-invalid="true" aria-describedby="own-story-error" @enderror></textarea>
            @error('body') <p id="own-story-error" class="text-meta leading-[1.6] text-gold">@digits($message)</p> @enderror
        </div>
        <label class="flex min-h-11 cursor-pointer items-start gap-3 leading-[1.7]">
            <input type="checkbox" wire:model="showName" class="mt-1 size-5 shrink-0 accent-sage">
            <span>{{ __('family.story_show_name') }}<span class="block text-meta text-muted">{{ __('family.story_show_name_hint') }}</span></span>
        </label>
        <button type="submit" wire:loading.attr="disabled" class="inline-flex min-h-13 cursor-pointer items-center justify-center rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70 md:self-start">{{ __('family.story_save') }}</button>
        @if ($saved)
            <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ $saved }}</p>
        @endif
    </form>
    @if ($exists)
        <button type="button" wire:click="remove" wire:confirm="{{ __('family.story_remove_confirm') }}" class="min-h-11 cursor-pointer self-start text-ui text-muted underline underline-offset-4 hover:text-ink">{{ __('family.story_remove') }}</button>
    @endif
</section>
