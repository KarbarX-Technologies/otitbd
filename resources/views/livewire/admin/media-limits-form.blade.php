@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $hint = 'text-meta leading-[1.6] text-muted';
@endphp
<form wire:submit="save" novalidate class="flex max-w-190 flex-col gap-6">
    <section class="flex flex-col gap-3" aria-labelledby="media-limits-heading">
        <h2 id="media-limits-heading" class="text-2xl">{{ __('admin.settings.media_heading') }}</h2>
        <p class="{{ $hint }}">{{ __('admin.settings.media_intro') }}</p>

        <div class="grid gap-5 md:grid-cols-2">
            @foreach ($fields as $name => $rule)
                <div class="flex flex-col gap-2">
                    <label for="limit-{{ $name }}" class="{{ $label }}">{{ __('admin.settings.field.'.$name) }}</label>
                    <input id="limit-{{ $name }}" type="text" inputmode="numeric" wire:model="limits.{{ $name }}" aria-describedby="limit-{{ $name }}-hint" class="{{ $field }}"
                        @error('limits.'.$name) aria-invalid="true" @enderror>
                    <p id="limit-{{ $name }}-hint" class="{{ $hint }}">@digits(__('admin.settings.range', ['min' => $rule['min'], 'max' => $rule['max'], 'default' => $rule['default']]))</p>
                    @error('limits.'.$name) <p class="{{ $error }}">@digits($message)</p> @enderror
                </div>
            @endforeach
        </div>
    </section>

    <button type="submit" wire:loading.attr="disabled"
        class="inline-flex min-h-13 cursor-pointer items-center justify-center self-start rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70">{{ __('admin.memorial.save') }}</button>
</form>
