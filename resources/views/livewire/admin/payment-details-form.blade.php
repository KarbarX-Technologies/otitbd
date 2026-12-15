@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $hint = 'text-meta leading-[1.6] text-muted';
@endphp
<form wire:submit="save" novalidate class="flex max-w-190 flex-col gap-6">
    <section class="flex flex-col gap-3" aria-labelledby="payment-heading">
        <h2 id="payment-heading" class="text-2xl">{{ __('admin.payment.heading') }}</h2>
        <p class="{{ $hint }}">{{ __('admin.payment.intro') }}</p>

        <div class="grid gap-5 md:grid-cols-2">
            <div class="flex flex-col gap-2">
                <label for="payment-bkash" class="{{ $label }}">{{ __('admin.payment.bkash_number') }}</label>
                <input id="payment-bkash" type="tel" inputmode="tel" wire:model="bkashNumber" placeholder="@digits('01XXXXXXXXX')" class="{{ $field }}"
                    @error('bkashNumber') aria-invalid="true" aria-describedby="payment-bkash-error" @enderror>
                @error('bkashNumber') <p id="payment-bkash-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>
            <div class="flex flex-col gap-2">
                <label for="payment-type" class="{{ $label }}">{{ __('admin.payment.bkash_type') }}</label>
                <div class="relative">
                    <select id="payment-type" wire:model="bkashType" class="{{ $field }} cursor-pointer appearance-none pr-9">
                        @foreach ($types as $type)
                            <option value="{{ $type }}">{{ __('contribute.bkash_type.'.$type) }}</option>
                        @endforeach
                    </select>
                    <x-icon name="chevron-down" class="pointer-events-none absolute top-3.75 right-3 size-4.5 text-muted" />
                </div>
            </div>
        </div>

        <div class="flex flex-col gap-2">
            <label for="payment-bank" class="{{ $label }}">{{ __('admin.payment.bank_details') }}</label>
            <textarea id="payment-bank" wire:model="bankDetails" rows="5" aria-describedby="payment-bank-hint"
                class="w-full rounded-field border border-field bg-surface-raised px-3.5 py-3 text-ui leading-[1.75] text-ink hover:border-sage-mid aria-invalid:border-gold"
                @error('bankDetails') aria-invalid="true" @enderror></textarea>
            <p id="payment-bank-hint" class="{{ $hint }}">{{ __('admin.payment.bank_hint') }}</p>
            @error('bankDetails') <p class="{{ $error }}">{{ $message }}</p> @enderror
        </div>
    </section>

    <button type="submit" wire:loading.attr="disabled"
        class="inline-flex min-h-13 cursor-pointer items-center justify-center self-start rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70">{{ __('admin.memorial.save') }}</button>
</form>
