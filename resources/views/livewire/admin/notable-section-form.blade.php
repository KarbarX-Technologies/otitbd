<form wire:submit="save" novalidate class="mb-12 flex max-w-190 flex-col gap-4">
    <section class="flex flex-col gap-3" aria-labelledby="notable-heading">
        <h2 id="notable-heading" class="text-2xl">{{ __('notable.title') }}</h2>
        <label class="flex min-h-11 cursor-pointer items-center gap-3 text-ui text-ink">
            <input type="checkbox" wire:model="enabled" class="size-5 accent-sage" aria-describedby="notable-hint">
            {{ __('admin.settings.notable_enabled') }}
        </label>
        <p id="notable-hint" class="text-meta leading-[1.6] text-muted">{{ __('admin.settings.notable_hint') }}</p>
    </section>

    <button type="submit" wire:loading.attr="disabled"
        class="inline-flex min-h-13 cursor-pointer items-center justify-center self-start rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70">{{ __('admin.memorial.save') }}</button>
</form>
