@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $hint = 'text-meta leading-[1.6] text-muted';
    $button = 'inline-flex min-h-13 cursor-pointer items-center justify-center self-start rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70';
@endphp
<div class="flex max-w-190 flex-col gap-10">
    <form wire:submit="save" novalidate class="flex flex-col gap-6" aria-labelledby="sms-heading">
        <div class="flex flex-col gap-2">
            <h2 id="sms-heading" class="text-2xl">{{ __('admin.integrations.sms_heading') }}</h2>
            <p class="{{ $hint }}">{{ __('admin.integrations.sms_intro') }}</p>
        </div>

        <div class="grid gap-5 md:grid-cols-2">
            <div class="flex flex-col gap-2">
                <label for="sms-provider" class="{{ $label }}">{{ __('admin.integrations.provider') }}</label>
                <select id="sms-provider" wire:model="provider" class="{{ $field }}" @error('provider') aria-invalid="true" aria-describedby="provider-error" @enderror>
                    @foreach ($providers as $option)
                        <option value="{{ $option }}">{{ $option === 'log' ? __('admin.integrations.provider_log') : $option }}</option>
                    @endforeach
                </select>
                @error('provider') <p id="provider-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>
            <div class="flex flex-col gap-2">
                <label for="sms-cost" class="{{ $label }}">{{ __('admin.integrations.cost') }}</label>
                <input id="sms-cost" type="text" inputmode="numeric" wire:model="costPaisa" aria-describedby="cost-hint" class="{{ $field }}" @error('costPaisa') aria-invalid="true" @enderror>
                <p id="cost-hint" class="{{ $hint }}">@digits(__('admin.integrations.cost_hint'))</p>
                @error('costPaisa') <p class="{{ $error }}">@digits($message)</p> @enderror
            </div>
            <div class="flex flex-col gap-2">
                <label for="sms-cap" class="{{ $label }}">{{ __('admin.integrations.cap') }}</label>
                <input id="sms-cap" type="text" inputmode="numeric" wire:model="dailyCap" aria-describedby="cap-hint" class="{{ $field }}" @error('dailyCap') aria-invalid="true" @enderror>
                <p id="cap-hint" class="{{ $hint }}">@digits(__('admin.integrations.cap_hint'))</p>
                @error('dailyCap') <p class="{{ $error }}">@digits($message)</p> @enderror
            </div>
            <div class="flex flex-col gap-2 md:col-span-2">
                <label for="sms-credentials" class="{{ $label }}">{{ __('admin.integrations.credentials') }}</label>
                <textarea id="sms-credentials" wire:model="credentials" rows="3" autocomplete="off" spellcheck="false" placeholder='{"api_key": "…", "senderid": "…"}'
                    aria-describedby="credentials-hint" class="w-full rounded-field border border-field bg-surface-raised px-3.5 py-2.5 font-mono text-meta text-ink hover:border-sage-mid aria-invalid:border-gold"
                    @error('credentials') aria-invalid="true" @enderror></textarea>
                <p id="credentials-hint" class="{{ $hint }}">{{ $hasCredentials ? __('admin.integrations.credentials_saved') : __('admin.integrations.credentials_none') }}</p>
                <div class="rounded-field bg-sage-tint px-4 py-3 text-meta leading-[1.7] text-ink">
                    <p class="font-medium">{{ __('admin.integrations.credentials_help') }}</p>
                    <p><span class="font-medium">BulkSmsBD</span>: <code>{"api_key": "…", "senderid": "…"}</code></p>
                    <p><span class="font-medium">BDBulkSms, GreenWeb</span>: <code>{"token": "…"}</code></p>
                    <p><span class="font-medium">MimSms</span>: <code>{"ApiKey": "…", "UserName": "…", "SenderName": "…"}</code></p>
                </div>
                @error('credentials') <p class="{{ $error }}">{{ $message }}</p> @enderror
            </div>
        </div>

        <button type="submit" wire:loading.attr="disabled" class="{{ $button }}">{{ __('admin.memorial.save') }}</button>
    </form>

    <form wire:submit="sendTest" novalidate class="flex flex-col gap-4 border-t border-line pt-8" aria-labelledby="sms-test-heading">
        <h2 id="sms-test-heading" class="text-2xl">{{ __('admin.integrations.test_heading') }}</h2>
        <p class="{{ $hint }}">{{ __('admin.integrations.test_intro') }}</p>
        <div class="flex max-w-100 flex-col gap-2">
            <label for="sms-test-phone" class="{{ $label }}">{{ __('admin.integrations.test_phone') }}</label>
            <input id="sms-test-phone" type="tel" inputmode="tel" autocomplete="off" wire:model="testPhone" placeholder="@digits('01712345678')" class="{{ $field }}"
                @error('testPhone') aria-invalid="true" aria-describedby="test-phone-error" @enderror>
            @error('testPhone') <p id="test-phone-error" class="{{ $error }}">{{ $message }}</p> @enderror
        </div>
        <button type="submit" wire:loading.attr="disabled" class="{{ $button }}">{{ __('admin.integrations.test_send') }}</button>
    </form>
</div>
