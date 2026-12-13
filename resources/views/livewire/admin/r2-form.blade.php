@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $hint = 'text-meta leading-[1.6] text-muted';
    $button = 'inline-flex min-h-13 cursor-pointer items-center justify-center self-start rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70';
    $plain = 'inline-flex min-h-11 cursor-pointer items-center rounded-button border border-line px-4 text-ui font-medium hover:border-sage-mid disabled:cursor-wait disabled:opacity-70';
    $inputs = [
        'account' => ['type' => 'text', 'hint' => 'account_hint'],
        'key' => ['type' => 'password', 'hint' => null],
        'secret' => ['type' => 'password', 'hint' => null],
        'mediaBucket' => ['type' => 'text', 'hint' => 'media_bucket_hint'],
        'publicUrl' => ['type' => 'url', 'hint' => 'public_url_hint'],
        'backupBucket' => ['type' => 'text', 'hint' => 'backup_bucket_hint'],
    ];
@endphp
<section class="flex max-w-190 flex-col gap-6 border-t border-line pt-8" aria-labelledby="r2-heading">
    <div class="flex flex-col gap-2">
        <h2 id="r2-heading" class="text-2xl">{{ __('admin.r2.heading') }}</h2>
        <p class="{{ $hint }}">{{ __('admin.r2.intro') }}</p>
    </div>

    <form wire:submit="save" novalidate class="flex flex-col gap-6">
        <div class="grid gap-5 md:grid-cols-2">
            @foreach ($inputs as $name => $input)
                <div class="flex flex-col gap-2">
                    <label for="r2-{{ $name }}" class="{{ $label }}">{{ __('admin.r2.field.'.$name) }}</label>
                    <input id="r2-{{ $name }}" type="{{ $input['type'] }}" wire:model="{{ $name }}" autocomplete="off" spellcheck="false" class="{{ $field }}"
                        @if ($input['hint'] || in_array($name, ['key', 'secret'], true)) aria-describedby="r2-{{ $name }}-hint" @endif
                        @error($name) aria-invalid="true" @enderror>
                    @if (in_array($name, ['key', 'secret'], true))
                        <p id="r2-{{ $name }}-hint" class="{{ $hint }}">{{ $hasKeys ? __('admin.r2.keys_saved') : __('admin.r2.keys_none') }}</p>
                    @elseif ($input['hint'])
                        <p id="r2-{{ $name }}-hint" class="{{ $hint }}">{{ __('admin.r2.'.$input['hint']) }}</p>
                    @endif
                    @error($name) <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>
        <button type="submit" wire:loading.attr="disabled" class="{{ $button }}">{{ __('admin.memorial.save') }}</button>
    </form>

    <div class="flex flex-col gap-3">
        <div class="flex flex-wrap gap-3">
            <button type="button" wire:click="testMedia" wire:loading.attr="disabled" class="{{ $plain }}">{{ __('admin.r2.test_media') }}</button>
            <button type="button" wire:click="testBackups" wire:loading.attr="disabled" class="{{ $plain }}">{{ __('admin.r2.test_backups') }}</button>
        </div>
        @error('r2') <p role="alert" class="{{ $error }}">{{ $message }}</p> @enderror
    </div>
</section>
