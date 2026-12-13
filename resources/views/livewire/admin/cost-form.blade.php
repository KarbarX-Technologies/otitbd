@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $hint = 'text-meta leading-[1.6] text-muted';
@endphp
<form wire:submit="save" novalidate class="flex max-w-190 flex-col gap-6">
    <div class="grid gap-5 md:grid-cols-2">
        <div class="flex flex-col gap-2">
            <label for="cost-category" class="{{ $label }}">{{ __('admin.cost.category') }}</label>
            <select id="cost-category" wire:model="category" class="{{ $field }}" @error('category') aria-invalid="true" aria-describedby="category-error" @enderror>
                <option value="">{{ __('admin.memorial.none_chosen') }}</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->value }}">{{ __('ledger.category.'.$category->value) }}</option>
                @endforeach
            </select>
            <p class="{{ $hint }}">{{ __('ledger.sms_note') }}</p>
            @error('category') <p id="category-error" class="{{ $error }}">{{ $message }}</p> @enderror
        </div>
        <div class="flex flex-col gap-2">
            <label for="cost-amount" class="{{ $label }}">{{ __('admin.cost.amount') }}</label>
            <input id="cost-amount" type="text" inputmode="decimal" wire:model="amount" placeholder="@digits('1200.50')" class="{{ $field }}"
                @error('amount') aria-invalid="true" aria-describedby="amount-error" @enderror>
            @error('amount') <p id="amount-error" class="{{ $error }}">@digits($message)</p> @enderror
        </div>
        <div class="flex flex-col gap-2">
            <label for="cost-date" class="{{ $label }}">{{ __('admin.cost.spent_on') }}</label>
            <input id="cost-date" type="date" wire:model="spentOn" class="{{ $field }}"
                @error('spentOn') aria-invalid="true" aria-describedby="date-error" @enderror>
            @error('spentOn') <p id="date-error" class="{{ $error }}">{{ $message }}</p> @enderror
        </div>
        <div class="flex flex-col gap-2">
            <label for="cost-note" class="{{ $label }}">{{ __('admin.cost.note') }}</label>
            <input id="cost-note" type="text" maxlength="200" wire:model="note" aria-describedby="note-hint" class="{{ $field }}"
                @error('note') aria-invalid="true" @enderror>
            <p id="note-hint" class="{{ $hint }}">{{ __('admin.cost.note_hint') }}</p>
            @error('note') <p class="{{ $error }}">{{ $message }}</p> @enderror
        </div>
    </div>

    <button type="submit" wire:loading.attr="disabled"
        class="inline-flex min-h-13 cursor-pointer items-center justify-center self-start rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70">{{ __('admin.memorial.save') }}</button>
</form>
