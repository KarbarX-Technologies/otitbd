{{-- The fields both the admin form and the family form edit. Needs $isLiving: a living person has no death date.
     $isOwnPage (family form only): your own page while alive has no visibility choice; only you see it. --}}
@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $hint = 'text-meta leading-[1.6] text-muted';
@endphp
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
@if ($isOwnPage ?? false)
<div class="flex flex-col gap-2">
    <p class="{{ $label }}">{{ __('admin.memorial.visibility') }}</p>
    <p class="leading-[1.7] text-ink">{{ __('editor.own_page_visibility') }}</p>
    @error('visibility') <p class="{{ $error }}">{{ $message }}</p> @enderror
</div>
@else
<fieldset class="flex flex-col gap-1">
    <legend class="{{ $label }} mb-2">{{ __('admin.memorial.visibility') }}</legend>
    @foreach (__('admin.memorial.visibility_options') as $value => $text)
        <label class="flex min-h-11 cursor-pointer items-center gap-3 text-ui text-ink">
            <input type="radio" wire:model.live="visibility" value="{{ $value }}" class="size-5 accent-sage"
                @error('visibility') aria-invalid="true" aria-describedby="visibility-error" @enderror>
            {{ $text }}
        </label>
    @endforeach
    @error('visibility') <p id="visibility-error" class="{{ $error }}">{{ $message }}</p> @enderror
    <label class="mt-2 flex min-h-11 cursor-pointer items-center gap-3 text-ui text-ink">
        <input type="checkbox" wire:model="showOnAnniversary" class="size-5 accent-sage" aria-describedby="anniversary-hint">
        {{ __('admin.memorial.show_on_anniversary') }}
    </label>
    <p id="anniversary-hint" class="text-meta leading-[1.6] text-muted">{{ __('admin.memorial.show_on_anniversary_hint') }}</p>
</fieldset>
@endif
