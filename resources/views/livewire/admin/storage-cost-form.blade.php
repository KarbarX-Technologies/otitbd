@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $hint = 'text-meta leading-[1.6] text-muted';
    $button = 'inline-flex min-h-13 cursor-pointer items-center justify-center self-start rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70';
@endphp
<section class="mt-10 flex max-w-190 flex-col gap-6 border-t border-line pt-8" aria-labelledby="storage-heading">
    <div class="flex flex-col gap-2">
        <h2 id="storage-heading" class="text-2xl">{{ __('admin.storage.heading') }}</h2>
        <p class="{{ $hint }}">{{ __('admin.storage.intro') }}</p>
    </div>

    <dl class="grid gap-3 rounded-field bg-sage-tint px-4 py-3 text-meta text-ink md:grid-cols-3">
        <div><dt class="text-muted">{{ __('admin.storage.media_now') }}</dt><dd class="font-medium">@digits($mediaGb) GB</dd></div>
        <div><dt class="text-muted">{{ __('admin.storage.backups_now') }}</dt><dd class="font-medium">@if ($backupGb === null){{ __('admin.storage.unknown') }}@else @digits($backupGb) GB @endif</dd></div>
        <div><dt class="text-muted">{{ __('admin.storage.month_cost') }}</dt><dd class="font-medium">৳@digits(\App\Support\Money::taka($monthPaisa))</dd></div>
    </dl>

    <form wire:submit="save" novalidate class="flex flex-col gap-6">
        <div class="grid gap-5 md:grid-cols-2">
            <div class="flex flex-col gap-2">
                <label for="storage-rate" class="{{ $label }}">{{ __('admin.storage.rate') }}</label>
                <input id="storage-rate" type="text" inputmode="numeric" wire:model="ratePaisa" aria-describedby="storage-rate-hint" class="{{ $field }}" @error('ratePaisa') aria-invalid="true" @enderror>
                <p id="storage-rate-hint" class="{{ $hint }}">@digits(__('admin.storage.rate_hint'))</p>
                @error('ratePaisa') <p class="{{ $error }}">@digits($message)</p> @enderror
            </div>
            <div class="flex flex-col gap-2">
                <label for="storage-free" class="{{ $label }}">{{ __('admin.storage.free') }}</label>
                <input id="storage-free" type="text" inputmode="numeric" wire:model="freeGb" aria-describedby="storage-free-hint" class="{{ $field }}" @error('freeGb') aria-invalid="true" @enderror>
                <p id="storage-free-hint" class="{{ $hint }}">@digits(__('admin.storage.free_hint'))</p>
                @error('freeGb') <p class="{{ $error }}">@digits($message)</p> @enderror
            </div>
        </div>
        <button type="submit" wire:loading.attr="disabled" class="{{ $button }}">{{ __('admin.memorial.save') }}</button>
    </form>
</section>
