{{-- Name, living or passed away, and years. $person is null for someone new. The form carries "group". --}}
@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $pill = 'flex min-h-12 cursor-pointer items-center justify-center rounded-full border border-field bg-surface-raised px-2 text-ui text-ink has-checked:border-sage has-checked:bg-sage has-checked:text-surface-raised has-focus-visible:outline-2 has-focus-visible:outline-gold';
    $living = old('living', $person === null ? null : ($person->is_living ? 'yes' : 'no'));
@endphp
<div class="flex flex-col gap-2">
    <label for="name-bn" class="{{ $label }}">{{ __('tree.name') }}</label>
    <input id="name-bn" name="name_bn" type="text" maxlength="120" autocomplete="off" value="{{ old('name_bn', $person?->name_bn) }}" class="{{ $field }}"
        @error('name_bn') aria-invalid="true" aria-describedby="name-bn-error" @enderror>
    @error('name_bn') <p id="name-bn-error" class="{{ $error }}">{{ $message }}</p> @enderror
</div>
@if ($facts ?? true)
    <fieldset class="flex min-w-0 flex-col" @error('living') aria-describedby="living-error" @enderror>
        <legend class="{{ $label }} mb-2">{{ __('tree.now') }}</legend>
        <div class="grid grid-cols-2 gap-2">
            @foreach (['yes' => 'tree.living', 'no' => 'tree.passed'] as $value => $text)
                <label class="{{ $pill }}"><input type="radio" id="living-{{ $value }}" name="living" value="{{ $value }}" class="sr-only" @checked($living === $value)>{{ __($text) }}</label>
            @endforeach
        </div>
        @error('living') <p id="living-error" class="{{ $error }} mt-2">{{ $message }}</p> @enderror
        {{-- Who will see the name, before it is saved. --}}
        <p class="mt-3 hidden rounded-card bg-sage-tint p-4 text-meta leading-[1.7] group-has-[#living-yes:checked]:block">{{ __('tree.living_note') }}</p>
        <p class="mt-3 hidden rounded-card bg-sage-tint p-4 text-meta leading-[1.7] group-has-[#living-no:checked]:block">{{ __('tree.passed_note') }}</p>
    </fieldset>
    @foreach (['birth', 'death'] as $which)
        <div @class(['flex flex-col gap-1', 'group-has-[#living-yes:checked]:hidden' => $which === 'death'])>
            <label for="{{ $which }}-year" class="{{ $label }} mb-1">{{ __("tree.{$which}_year") }}</label>
            <input id="{{ $which }}-year" name="{{ $which }}_year" type="text" inputmode="numeric" maxlength="4" autocomplete="off" placeholder="{{ __("tree.{$which}_example") }}"
                value="@digits((string) old($which.'_year', $person?->{$which.'_year'}))" class="{{ $field }}" @error($which.'_year') aria-invalid="true" aria-describedby="{{ $which }}-year-error" @enderror>
            @error($which.'_year') <p id="{{ $which }}-year-error" class="{{ $error }}">{{ $message }}</p> @enderror
            <label class="flex min-h-11 cursor-pointer items-center gap-3 text-meta"><input type="checkbox" name="{{ $which }}_about" value="1" class="size-5 accent-sage" @checked(old($which.'_about', $person?->{$which.'_about'}))>{{ __('tree.about') }}</label>
        </div>
    @endforeach
@endif
