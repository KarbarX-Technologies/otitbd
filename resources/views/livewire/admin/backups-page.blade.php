@php
    use Illuminate\Support\Number;
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $hint = 'text-meta leading-[1.6] text-muted';
    $check = 'flex min-h-11 cursor-pointer items-center gap-3 text-ui text-ink';
    $button = 'inline-flex min-h-13 cursor-pointer items-center justify-center self-start rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70';
    $plain = 'inline-flex min-h-11 cursor-pointer items-center self-start rounded-button border border-line px-4 text-ui font-medium hover:border-sage-mid disabled:cursor-wait disabled:opacity-70';
    $zone = config('app.display_timezone');
@endphp
<div class="flex max-w-190 flex-col gap-10">
    {{-- Now --}}
    <section class="flex flex-col gap-3" aria-labelledby="backup-now-heading">
        <h2 id="backup-now-heading" class="text-2xl">{{ __('admin.backups.now_heading') }}</h2>
        <p class="{{ $hint }}">
            @if ($next)
                @digits(__('admin.backups.next', ['time' => $next->format('Y-m-d H:i')]))
            @else
                {{ __('admin.backups.schedule_off') }}
            @endif
        </p>
        <button type="button" wire:click="backupNow" wire:loading.attr="disabled" @disabled($busy) class="{{ $button }}">{{ $busy ? __('admin.backups.busy_short') : __('admin.backups.backup_now') }}</button>
        @error('backup') <p role="alert" class="{{ $error }}">{{ $message }}</p> @enderror
        <p class="{{ $hint }}">{{ __('admin.backups.restore_note') }} <code>php artisan otitbd:backup-restore &lt;file&gt; --from=r2</code></p>
    </section>

    {{-- Settings --}}
    <form wire:submit="save" novalidate class="flex flex-col gap-6 border-t border-line pt-8" aria-labelledby="backup-settings-heading">
        <h2 id="backup-settings-heading" class="text-2xl">{{ __('admin.backups.settings_heading') }}</h2>

        <label class="{{ $check }}"><input type="checkbox" wire:model="enabled" class="size-5 accent-sage"> {{ __('admin.backups.enabled') }}</label>

        <div class="grid gap-5 md:grid-cols-2">
            <div class="flex flex-col gap-2">
                <label for="backup-frequency" class="{{ $label }}">{{ __('admin.backups.frequency') }}</label>
                <select id="backup-frequency" wire:model="frequency" class="{{ $field }}" @error('frequency') aria-invalid="true" @enderror>
                    @foreach ($frequencies as $hours)
                        <option value="{{ $hours }}">{{ __('admin.backups.every.'.$hours) }}</option>
                    @endforeach
                </select>
                @error('frequency') <p class="{{ $error }}">{{ $message }}</p> @enderror
            </div>
            <div class="flex flex-col gap-2">
                <label for="backup-hour" class="{{ $label }}">{{ __('admin.backups.start_hour') }}</label>
                <input id="backup-hour" type="text" inputmode="numeric" wire:model="startHour" aria-describedby="backup-hour-hint" class="{{ $field }}" @error('startHour') aria-invalid="true" @enderror>
                <p id="backup-hour-hint" class="{{ $hint }}">@digits(__('admin.backups.start_hour_hint'))</p>
                @error('startHour') <p class="{{ $error }}">@digits($message)</p> @enderror
            </div>
            <div class="flex flex-col gap-2">
                <label for="backup-local-days" class="{{ $label }}">{{ __('admin.backups.local_keep') }}</label>
                <input id="backup-local-days" type="text" inputmode="numeric" wire:model="localKeepDays" class="{{ $field }}" @error('localKeepDays') aria-invalid="true" @enderror>
                @error('localKeepDays') <p class="{{ $error }}">@digits($message)</p> @enderror
            </div>
        </div>

        <fieldset class="flex flex-col gap-3 rounded-card border border-line bg-surface p-4 md:p-5">
            <legend class="sr-only">{{ __('admin.backups.dest.r2') }}</legend>
            <label class="{{ $check }}"><input type="checkbox" wire:model="r2Enabled" class="size-5 accent-sage" @error('r2Enabled') aria-invalid="true" @enderror> {{ __('admin.backups.r2_enabled') }}</label>
            @unless ($r2Configured)
                <p class="{{ $hint }}">{{ __('admin.backups.r2_not_set') }}</p>
            @endunless
            @error('r2Enabled') <p class="{{ $error }}">{{ $message }}</p> @enderror
            <div class="flex max-w-80 flex-col gap-2">
                <label for="backup-r2-days" class="{{ $label }}">{{ __('admin.backups.keep_days') }}</label>
                <input id="backup-r2-days" type="text" inputmode="numeric" wire:model="r2KeepDays" class="{{ $field }}" @error('r2KeepDays') aria-invalid="true" @enderror>
                @error('r2KeepDays') <p class="{{ $error }}">@digits($message)</p> @enderror
            </div>
        </fieldset>

        <fieldset class="flex flex-col gap-3 rounded-card border border-line bg-surface p-4 md:p-5">
            <legend class="sr-only">{{ __('admin.backups.dest.dropbox') }}</legend>
            <label class="{{ $check }}"><input type="checkbox" wire:model="dropboxEnabled" class="size-5 accent-sage" @error('dropboxEnabled') aria-invalid="true" @enderror> {{ __('admin.backups.dropbox_enabled') }}</label>
            @error('dropboxEnabled') <p class="{{ $error }}">{{ $message }}</p> @enderror
            <div class="grid gap-5 md:grid-cols-2">
                <div class="flex flex-col gap-2">
                    <label for="backup-dropbox-days" class="{{ $label }}">{{ __('admin.backups.keep_days') }}</label>
                    <input id="backup-dropbox-days" type="text" inputmode="numeric" wire:model="dropboxKeepDays" class="{{ $field }}" @error('dropboxKeepDays') aria-invalid="true" @enderror>
                    @error('dropboxKeepDays') <p class="{{ $error }}">@digits($message)</p> @enderror
                </div>
                <div class="flex flex-col gap-2">
                    <label for="backup-dropbox-folder" class="{{ $label }}">{{ __('admin.backups.dropbox_folder') }}</label>
                    <input id="backup-dropbox-folder" type="text" wire:model="dropboxFolder" class="{{ $field }}" @error('dropboxFolder') aria-invalid="true" @enderror>
                    @error('dropboxFolder') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
            </div>
        </fieldset>

        <button type="submit" wire:loading.attr="disabled" class="{{ $button }}">{{ __('admin.memorial.save') }}</button>
    </form>

    {{-- Dropbox connection --}}
    <section class="flex flex-col gap-4 border-t border-line pt-8" aria-labelledby="dropbox-heading">
        <h2 id="dropbox-heading" class="text-2xl">{{ __('admin.backups.dropbox_heading') }}</h2>
        @if ($dropboxConnected)
            <p class="text-ui text-ink">{{ __('admin.backups.dropbox_is_connected') }}</p>
            <button type="button" wire:click="disconnectDropbox" wire:confirm="{{ __('admin.backups.dropbox_disconnect_confirm') }}" class="{{ $plain }}">{{ __('admin.backups.dropbox_disconnect') }}</button>
        @else
            <p class="{{ $hint }}">{{ __('admin.backups.dropbox_steps') }}</p>
            <form wire:submit="saveDropboxApp" novalidate class="grid gap-5 md:grid-cols-2">
                <div class="flex flex-col gap-2">
                    <label for="dropbox-key" class="{{ $label }}">{{ __('admin.backups.dropbox_app_key') }}</label>
                    <input id="dropbox-key" type="text" autocomplete="off" spellcheck="false" wire:model="dropboxAppKey" class="{{ $field }}" @error('dropboxAppKey') aria-invalid="true" @enderror>
                    @error('dropboxAppKey') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-col gap-2">
                    <label for="dropbox-secret" class="{{ $label }}">{{ __('admin.backups.dropbox_app_secret') }}</label>
                    <input id="dropbox-secret" type="password" autocomplete="off" wire:model="dropboxAppSecret" class="{{ $field }}" @error('dropboxAppSecret') aria-invalid="true" @enderror>
                    @error('dropboxAppSecret') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="{{ $plain }}">{{ __('admin.backups.dropbox_save_app') }}</button>
            </form>
            @if ($dropboxAuthorizeUrl)
                <form wire:submit="connectDropbox" novalidate class="flex flex-col gap-3">
                    <a href="{{ $dropboxAuthorizeUrl }}" target="_blank" rel="noopener noreferrer" class="self-start text-ui font-medium underline decoration-sage-mid underline-offset-5">{{ __('admin.backups.dropbox_open') }}</a>
                    <div class="flex max-w-120 flex-col gap-2">
                        <label for="dropbox-code" class="{{ $label }}">{{ __('admin.backups.dropbox_code') }}</label>
                        <input id="dropbox-code" type="text" autocomplete="off" spellcheck="false" wire:model="dropboxCode" class="{{ $field }}" @error('dropboxCode') aria-invalid="true" @enderror>
                        @error('dropboxCode') <p class="{{ $error }}">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="{{ $plain }}">{{ __('admin.backups.dropbox_connect') }}</button>
                </form>
            @endif
        @endif
    </section>

    {{-- History --}}
    <section class="flex flex-col gap-3 border-t border-line pt-8" aria-labelledby="backup-history-heading">
        <h2 id="backup-history-heading" class="text-2xl">{{ __('admin.backups.history_heading') }}</h2>
        <x-admin.table :empty="$history === []">
            <thead>
                <tr>
                    <th scope="col">{{ __('admin.backups.col.when') }}</th>
                    <th scope="col">{{ __('admin.col.status') }}</th>
                    <th scope="col">{{ __('admin.backups.col.file') }}</th>
                    <th scope="col">{{ __('admin.backups.col.copies') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('admin.backups.delete') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($history as $run)
                    <tr>
                        <td class="whitespace-nowrap">@digits(\Carbon\CarbonImmutable::parse($run['at'] ?? $run['started_at'] ?? 'now')->setTimezone($zone)->format('Y-m-d H:i'))</td>
                        <td>
                            <span class="whitespace-nowrap">{{ __('admin.backups.status.'.($run['status'] ?? 'failed')) }}</span>
                            @if (! empty($run['message']))
                                <span class="block text-meta text-muted">{{ $run['message'] }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap">{{ $run['file'] ?? '' }}@if (isset($run['size'])) <span class="text-muted">(@digits(Number::fileSize($run['size'], 1)))</span>@endif</td>
                        <td class="whitespace-nowrap">{{ collect($run['uploaded'] ?? [])->map(fn ($key) => __('admin.backups.dest.'.$key))->implode(', ') }}</td>
                        <td>
                            @isset($run['at'])
                                <button type="button" wire:click="deleteRun(@js($run['at']))" wire:confirm="{{ __('admin.backups.delete_confirm') }}"
                                    class="inline-flex min-h-11 cursor-pointer items-center text-meta text-muted underline decoration-line-dashed underline-offset-5 hover:text-gold">{{ __('admin.backups.delete') }}</button>
                            @endisset
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-admin.table>
        @error('delete')
            <p class="text-meta leading-[1.6] text-gold">{{ $message }}</p>
        @enderror
        <p class="{{ $hint }}">@digits(__('admin.backups.local_count', ['count' => count($localFiles)]))</p>
    </section>
</div>
