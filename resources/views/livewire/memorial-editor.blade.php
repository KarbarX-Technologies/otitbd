<form wire:submit="save" novalidate class="flex flex-col gap-8">
    @include('livewire.partials.memorial-fields')

    @if ($memorialId === null && ! $isOwnPage)
        <p class="-mt-5 text-meta leading-[1.6] text-muted">{{ __('editor.privacy_hint') }}</p>
    @endif

    <button type="submit" wire:loading.attr="disabled"
        class="inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70 md:w-auto md:self-start">{{ __('editor.save') }}</button>
</form>
