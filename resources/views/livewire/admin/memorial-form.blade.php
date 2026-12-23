@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $hint = 'text-meta leading-[1.6] text-muted';
@endphp
<form wire:submit="save" novalidate class="flex max-w-190 flex-col gap-8">
    {{-- Living --}}
    <fieldset class="flex flex-col gap-3 rounded-card border border-line bg-surface p-4 md:p-5">
        <legend class="sr-only">{{ __('admin.memorial.is_living') }}</legend>
        <label class="flex min-h-11 cursor-pointer items-center gap-3 text-ui text-ink">
            <input type="checkbox" wire:model.live="isLiving" class="size-5 accent-sage">
            {{ __('admin.memorial.is_living') }}
        </label>
        @if ($isLiving)
            <label class="flex min-h-11 cursor-pointer items-center gap-3 text-ui text-ink">
                <input type="checkbox" wire:model.live="livingConsent" class="size-5 accent-sage"
                    @error('livingConsent') aria-invalid="true" aria-describedby="consent-error" @enderror>
                {{ __('admin.memorial.living_consent') }}
            </label>
            <p class="{{ $hint }}">{{ __('admin.memorial.living_hint') }}</p>
            @error('livingConsent') <p id="consent-error" class="{{ $error }}">{{ $message }}</p> @enderror
        @endif
    </fieldset>

    @include('livewire.partials.memorial-fields')

    {{-- বরেণ্য --}}
    <fieldset class="flex flex-col gap-3 rounded-card border border-line bg-surface p-4 md:p-5">
        <legend class="{{ $label }} px-1">{{ __('notable.title') }}</legend>
        <p class="{{ $hint }}">{{ __('admin.memorial.notable_hint') }}</p>
        <div class="flex flex-col gap-2">
            <label for="notable-field" class="{{ $label }}">{{ __('admin.memorial.notable_field') }}</label>
            <select id="notable-field" wire:model.live="notableField" class="{{ $field }}">
                <option value="">{{ __('admin.memorial.notable_none') }}</option>
                @foreach (\App\Enums\NotableField::cases() as $case)
                    <option value="{{ $case->value }}">{{ __('notable.fields.'.$case->value) }}</option>
                @endforeach
            </select>
        </div>
        @if ($notableField !== '')
            <div class="flex flex-col gap-2">
                <label for="sources" class="{{ $label }}">{{ __('notable.sources') }}</label>
                <textarea id="sources" rows="4" wire:model="sourcesText" aria-describedby="sources-hint" class="{{ $field }} h-auto py-3 font-mono text-meta"
                    @error('sourcesText') aria-invalid="true" @enderror></textarea>
                <p id="sources-hint" class="{{ $hint }}">{{ __('admin.memorial.sources_hint') }}</p>
                @error('sourcesText') <p class="{{ $error }}">{{ $message }}</p> @enderror
            </div>
        @endif
    </fieldset>

    {{-- Funding and owner --}}
    <div class="grid gap-5 md:grid-cols-2">
        <div class="flex flex-col gap-2">
            <label for="funded-until" class="{{ $label }}">{{ __('admin.memorial.funded_until') }}</label>
            <input id="funded-until" type="text" inputmode="numeric" maxlength="4" wire:model="fundedUntil" placeholder="@digits('2035')" class="{{ $field }}"
                @error('fundedUntil') aria-invalid="true" aria-describedby="funded-error" @enderror>
            @error('fundedUntil') <p id="funded-error" class="{{ $error }}">{{ $message }}</p> @enderror
        </div>
        <div class="flex flex-col gap-2">
            <label for="owner-phone" class="{{ $label }}">{{ __('admin.memorial.owner') }}</label>
            <input id="owner-phone" type="text" autocapitalize="none" autocomplete="off" wire:model="ownerPhone" placeholder="@digits('01XXXXXXXXX')" aria-describedby="owner-hint" class="{{ $field }}"
                @error('ownerPhone') aria-invalid="true" @enderror>
            <p id="owner-hint" class="{{ $hint }}">{{ __('admin.memorial.owner_hint') }}</p>
            @error('ownerPhone') <p class="{{ $error }}">@digits($message)</p> @enderror
            @if ($nextOwners->isNotEmpty())
                <p class="{{ $hint }}">{{ __('admin.memorial.next_owners') }}</p>
                <ul class="flex flex-wrap gap-2">
                    @foreach ($nextOwners as $member)
                        @php($contact = $member->user->phone !== null ? \App\Support\Phone::local($member->user->phone) : $member->user->email)
                        <li><button type="button" wire:click="$set('ownerPhone', {{ Js::from($contact) }})" class="inline-flex min-h-11 cursor-pointer items-center rounded-button border border-sage-mid px-4 text-ui text-sage hover:bg-sage-tint">{{ $member->label() }}@if ($member->relation) · {{ $member->relation }}@endif</button></li>
                    @endforeach
                </ul>
            @endif
            @if ($hasOwner)
                <label for="transfer-reason" class="{{ $label }}">{{ __('admin.memorial.transfer_reason') }}</label>
                <input id="transfer-reason" type="text" maxlength="1000" wire:model="transferReason" class="{{ $field }}" @error('transferReason') aria-invalid="true" @enderror>
                @error('transferReason') <p class="{{ $error }}">{{ $message }}</p> @enderror
            @endif
        </div>
    </div>

    <button type="submit" wire:loading.attr="disabled"
        class="inline-flex min-h-13 cursor-pointer items-center justify-center self-start rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70">{{ __('admin.memorial.save') }}</button>
</form>
