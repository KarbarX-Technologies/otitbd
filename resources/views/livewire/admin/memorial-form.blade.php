@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $hint = 'text-meta leading-[1.6] text-muted';
@endphp
<form wire:submit="save" novalidate class="flex max-w-190 flex-col gap-8">
    {{-- Name --}}
    <div class="grid gap-5 md:grid-cols-2">
        <div class="flex flex-col gap-2">
            <label for="name-bn" class="{{ $label }}">{{ __('admin.memorial.name_bn') }}</label>
            <input id="name-bn" type="text" wire:model="nameBn" required autocomplete="off" class="{{ $field }}"
                @error('nameBn') aria-invalid="true" aria-describedby="name-bn-error" @enderror>
            @error('nameBn') <p id="name-bn-error" class="{{ $error }}">{{ $message }}</p> @enderror
        </div>
        <div class="flex flex-col gap-2">
            <label for="name-en" class="{{ $label }}">{{ __('admin.memorial.name_en') }}</label>
            <input id="name-en" type="text" lang="en" wire:model="nameEn" autocomplete="off" class="{{ $field }}"
                @error('nameEn') aria-invalid="true" aria-describedby="name-en-error" @enderror>
            @error('nameEn') <p id="name-en-error" class="{{ $error }}">{{ $message }}</p> @enderror
        </div>
    </div>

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

    {{-- Dates --}}
    <div class="grid gap-5 md:grid-cols-2">
        @foreach (['birth' => $birthPrecision, 'death' => $deathPrecision] as $which => $precision)
            @continue($which === 'death' && $isLiving)
            <fieldset class="flex min-w-0 flex-col gap-2">
                <legend class="{{ $label }} mb-2">{{ __("admin.memorial.$which") }}</legend>
                <div class="grid grid-cols-2 gap-2.5">
                    <div class="relative">
                        <select wire:model.live="{{ $which }}Precision" aria-label="{{ __("admin.memorial.$which") }}" class="{{ $field }} cursor-pointer appearance-none pr-9">
                            @foreach (__('admin.memorial.precision') as $value => $text)
                                <option value="{{ $value }}">{{ $text }}</option>
                            @endforeach
                        </select>
                        <x-icon name="chevron-down" class="pointer-events-none absolute top-3.75 right-3 size-4.5 text-muted" />
                    </div>
                    @if ($precision === 'day')
                        <input type="date" wire:model="{{ $which }}Value" max="{{ now(config('app.display_timezone'))->format('Y-m-d') }}" aria-label="{{ __('admin.memorial.date') }}" class="{{ $field }}"
                            @error($which.'Value') aria-invalid="true" aria-describedby="{{ $which }}-error" @enderror>
                    @elseif ($precision !== '')
                        <input type="text" inputmode="numeric" maxlength="4" wire:model="{{ $which }}Value" aria-label="{{ __('admin.memorial.year') }}" placeholder="@digits('1971')" class="{{ $field }}"
                            @error($which.'Value') aria-invalid="true" aria-describedby="{{ $which }}-error" @enderror>
                    @endif
                </div>
                @error($which.'Value') <p id="{{ $which }}-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </fieldset>
        @endforeach
    </div>

    {{-- Place --}}
    <fieldset class="flex min-w-0 flex-col gap-2">
        <legend class="{{ $label }} mb-2">{{ __('admin.memorial.place') }}</legend>
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <x-area-combobox level="district" :options="$districts" :selected="$district" :empty-label="__('admin.memorial.none_chosen')" wire:key="district" />
            <x-area-combobox level="upazila" :options="$upazilas" :selected="$upazila" :empty-label="__('admin.memorial.none_chosen')" wire:key="upazila-{{ $district }}"
                :disabled-hint="$district === null ? __('search.district_first') : null" />
            <x-area-combobox level="union" :options="$unions" :selected="$union" :empty-label="__('admin.memorial.none_chosen')" wire:key="union-{{ $upazila }}"
                :disabled-hint="$upazila === null ? __('search.upazila_first') : null" />
            <div class="flex min-w-0 flex-col gap-1">
                <label for="village" class="text-label leading-[1.4] text-muted">{{ __('search.village') }}</label>
                <input id="village" type="text" wire:model="village" autocomplete="off"
                    class="h-12 w-full rounded-field border border-field bg-surface px-3.5 text-ui text-ink hover:border-sage-mid">
            </div>
        </div>
        @error('village') <p class="{{ $error }}">{{ $message }}</p> @enderror
    </fieldset>

    {{-- Story --}}
    <div class="flex flex-col gap-2">
        <label for="story" class="{{ $label }}">{{ __('admin.memorial.story') }}</label>
        <textarea id="story" wire:model="story" rows="10" aria-describedby="story-hint"
            class="w-full rounded-field border border-field bg-surface-raised px-3.5 py-3 text-ui leading-[1.75] text-ink hover:border-sage-mid aria-invalid:border-gold"
            @error('story') aria-invalid="true" @enderror></textarea>
        <p id="story-hint" class="{{ $hint }}">{{ __('admin.memorial.story_hint') }}</p>
        @error('story') <p class="{{ $error }}">{{ $message }}</p> @enderror
    </div>

    {{-- Visibility --}}
    <fieldset class="flex flex-col gap-1">
        <legend class="{{ $label }} mb-2">{{ __('admin.memorial.visibility') }}</legend>
        @foreach (__('admin.memorial.visibility_options') as $value => $text)
            <label class="flex min-h-11 cursor-pointer items-center gap-3 text-ui text-ink">
                <input type="radio" wire:model.live="visibility" value="{{ $value }}" class="size-5 accent-sage">
                {{ $text }}
            </label>
        @endforeach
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
            <input id="owner-phone" type="tel" inputmode="tel" wire:model="ownerPhone" placeholder="@digits('01XXXXXXXXX')" aria-describedby="owner-hint" class="{{ $field }}"
                @error('ownerPhone') aria-invalid="true" @enderror>
            <p id="owner-hint" class="{{ $hint }}">{{ __('admin.memorial.owner_hint') }}</p>
            @error('ownerPhone') <p class="{{ $error }}">@digits($message)</p> @enderror
        </div>
    </div>

    <button type="submit" wire:loading.attr="disabled"
        class="inline-flex min-h-13 cursor-pointer items-center justify-center self-start rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70">{{ __('admin.memorial.save') }}</button>
</form>
