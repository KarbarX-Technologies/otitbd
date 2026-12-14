@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $hint = 'text-meta leading-[1.6] text-muted';
    $quiet = 'min-h-11 cursor-pointer text-ui text-muted underline underline-offset-4 hover:text-ink';
@endphp
<section class="flex flex-col gap-5 border-t border-line pt-8" aria-labelledby="heirs-heading">
    <div class="flex flex-col gap-2">
        <h2 id="heirs-heading" class="font-serif text-2xl font-medium text-ink">{{ __('heirs.heading') }}</h2>
        <p class="max-w-[60ch] leading-[1.7]">{{ __('heirs.intro') }}</p>
    </div>

    @if ($heirs->isEmpty())
        <p class="{{ $hint }}">{{ __('heirs.empty') }}</p>
    @else
        <ul class="flex flex-col divide-y divide-line border-y border-line">
            @foreach ($heirs as $heir)
                <li wire:key="heir-{{ $heir->id }}" class="flex items-center justify-between gap-4 py-3">
                    <div class="flex min-w-0 flex-col">
                        <span class="text-ui font-medium text-ink">@digits(\App\Support\Phone::local($heir->phone))</span>
                        @if ($heir->note)
                            <span class="text-meta text-muted">{{ $heir->note }}</span>
                        @endif
                    </div>
                    <button type="button" wire:click="remove({{ $heir->id }})" wire:confirm="{{ __('heirs.remove_confirm') }}" class="{{ $quiet }} shrink-0">{{ __('heirs.remove') }}</button>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($heirs->count() < $max)
        <form wire:submit="add" novalidate class="flex flex-col gap-4">
            <div class="grid gap-4 md:grid-cols-2">
                <div class="flex flex-col gap-2">
                    <label for="heir-phone" class="{{ $label }}">{{ __('heirs.phone') }}</label>
                    <input id="heir-phone" type="tel" inputmode="tel" autocomplete="off" wire:model="phone" placeholder="@digits('01XXXXXXXXX')" class="{{ $field }}"
                        @error('phone') aria-invalid="true" aria-describedby="heir-phone-error" @enderror>
                    @error('phone') <p id="heir-phone-error" class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-col gap-2">
                    <label for="heir-note" class="{{ $label }}">{{ __('heirs.note') }}</label>
                    <input id="heir-note" type="text" autocomplete="off" wire:model="note" placeholder="{{ __('heirs.note_placeholder') }}" class="{{ $field }}"
                        @error('note') aria-invalid="true" aria-describedby="heir-note-error" @enderror>
                    @error('note') <p id="heir-note-error" class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
            </div>
            <button type="submit" wire:loading.attr="disabled"
                class="inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid px-6 text-ui font-medium text-sage hover:bg-sage-tint disabled:cursor-wait disabled:opacity-70 md:w-auto md:self-start">{{ __('heirs.add') }}</button>
        </form>
    @else
        <p class="{{ $hint }}">@digits(__('heirs.full', ['max' => $max]))</p>
    @endif
</section>
