@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $hint = 'text-meta leading-[1.6] text-muted';
    $quiet = 'min-h-11 cursor-pointer text-ui text-muted underline underline-offset-4 hover:text-ink';
    $text = [
        'tooMany' => __('heirs.claim.file_many', ['count' => \App\Support\ClaimFiles::MAX_FILES]),
        'badType' => __('heirs.claim.file_type'),
        'tooBig' => __('heirs.claim.file_big', ['mb' => \App\Support\ClaimFiles::MAX_BYTES / 1024 / 1024]),
    ];
@endphp
<section class="flex flex-col gap-5 border-t border-line pt-8" aria-labelledby="claim-heading">
    <div class="flex flex-col gap-2">
        <h2 id="claim-heading" class="font-serif text-2xl font-medium text-ink">{{ __('heirs.claim.heading') }}</h2>
        <p class="max-w-[60ch] leading-[1.7]">{{ __('heirs.claim.intro') }}</p>
    </div>

    @foreach ($waitingClaims as $claim)
        <p wire:key="claim-{{ $claim->id }}" class="rounded-field border border-line bg-surface px-4 py-3 text-meta text-ink">{{ __('heirs.claim.waiting', ['name' => $claim->claimed_name]) }}</p>
    @endforeach

    @if (! $canClaim)
        <p class="rounded-card border border-line bg-surface p-5 leading-[1.7]">{{ __('heirs.claim.need_phone') }}
            <a href="{{ route('account.edit') }}" class="font-medium text-sage underline underline-offset-4">{{ __('account.link') }}</a></p>
    @else
        <form x-data="claimUpload({{ Js::from($text) }}, {{ \App\Support\ClaimFiles::MAX_FILES }}, {{ \App\Support\ClaimFiles::MAX_BYTES }}, {{ Js::from(\App\Support\ClaimFiles::TYPES) }})"
            x-on:submit.prevent="send" novalidate class="flex flex-col gap-5">
            <div class="grid gap-5 md:grid-cols-2">
                <div class="flex flex-col gap-2">
                    <label for="claim-name" class="{{ $label }}">{{ __('heirs.claim.name') }}</label>
                    <input id="claim-name" type="text" wire:model="personName" autocomplete="off" class="{{ $field }}"
                        @error('personName') aria-invalid="true" aria-describedby="claim-name-error" @enderror>
                    @error('personName') <p id="claim-name-error" class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-col gap-2">
                    <label for="claim-phone" class="{{ $label }}">{{ __('heirs.claim.phone') }}</label>
                    <input id="claim-phone" type="tel" inputmode="tel" wire:model="personPhone" autocomplete="off" placeholder="@digits('01XXXXXXXXX')" class="{{ $field }}"
                        @error('personPhone') aria-invalid="true" aria-describedby="claim-phone-error" @enderror>
                    @error('personPhone') <p id="claim-phone-error" class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex flex-col gap-2">
                <label for="claim-relation" class="{{ $label }}">{{ __('heirs.claim.relation') }}</label>
                <input id="claim-relation" type="text" wire:model="relation" autocomplete="off" placeholder="{{ __('heirs.note_placeholder') }}" class="{{ $field }}"
                    @error('relation') aria-invalid="true" @enderror>
                @error('relation') <p class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <fieldset class="flex min-w-0 flex-col gap-2">
                <legend class="{{ $label }} mb-2">{{ __('heirs.report.date') }}</legend>
                <div class="grid grid-cols-2 gap-2.5">
                    <div class="relative">
                        <select wire:model.live="deathPrecision" aria-label="{{ __('heirs.report.date') }}" class="{{ $field }} cursor-pointer appearance-none pr-9">
                            @foreach (__('admin.memorial.precision') as $value => $optionText)
                                @continue($value === '')
                                <option value="{{ $value }}">{{ $optionText }}</option>
                            @endforeach
                        </select>
                        <x-icon name="chevron-down" class="pointer-events-none absolute top-3.75 right-3 size-4.5 text-muted" />
                    </div>
                    @if ($deathPrecision === 'day')
                        <input type="date" wire:model="deathValue" max="{{ now(config('app.display_timezone'))->format('Y-m-d') }}" aria-label="{{ __('admin.memorial.date') }}" class="{{ $field }}"
                            @error('deathValue') aria-invalid="true" aria-describedby="claim-death-error" @enderror>
                    @else
                        <input type="text" inputmode="numeric" maxlength="4" wire:model="deathValue" aria-label="{{ __('admin.memorial.year') }}" placeholder="@digits('2026')" class="{{ $field }}"
                            @error('deathValue') aria-invalid="true" aria-describedby="claim-death-error" @enderror>
                    @endif
                </div>
                @error('deathValue') <p id="claim-death-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </fieldset>

            <div class="flex flex-col gap-2">
                <label for="claim-note" class="{{ $label }}">{{ __('heirs.report.note') }}</label>
                <textarea id="claim-note" wire:model="note" rows="4"
                    class="w-full rounded-field border border-field bg-surface-raised px-3.5 py-3 text-ui leading-[1.75] text-ink hover:border-sage-mid aria-invalid:border-gold"
                    @error('note') aria-invalid="true" @enderror></textarea>
                @error('note') <p class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            @if ($filesOffered)
                <div class="flex flex-col gap-2">
                    <span class="{{ $label }}">{{ __('heirs.claim.files') }}</span>
                    <p class="{{ $hint }}">@digits(__('heirs.claim.files_hint', ['count' => \App\Support\ClaimFiles::MAX_FILES, 'mb' => \App\Support\ClaimFiles::MAX_BYTES / 1024 / 1024]))</p>
                    <ul class="flex flex-col gap-1.5" x-show="files.length">
                        <template x-for="(item, index) in files" :key="item.key">
                            <li class="flex items-center justify-between gap-3 text-meta text-ink">
                                <span class="min-w-0 truncate" x-text="item.file.name"></span>
                                <span x-show="sending" class="text-muted" x-text="item.percent + '%'"></span>
                                <button type="button" x-show="!sending" x-on:click="drop(index)" class="{{ $quiet }} shrink-0">{{ __('heirs.remove') }}</button>
                            </li>
                        </template>
                    </ul>
                    <label x-show="files.length < {{ \App\Support\ClaimFiles::MAX_FILES }}" class="inline-flex min-h-11 cursor-pointer items-center justify-center self-start rounded-button border border-sage-mid px-4 text-ui text-sage hover:bg-sage-tint">
                        {{ __('heirs.claim.add_files') }}
                        <input type="file" multiple accept="{{ implode(',', \App\Support\ClaimFiles::TYPES) }}" x-on:change="pick" class="sr-only">
                    </label>
                    <p x-show="problem" x-text="problem" class="{{ $error }}" role="alert"></p>
                </div>
            @endif

            <button type="submit" x-bind:disabled="sending"
                class="inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-ui font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70 md:w-auto md:self-start">
                <span x-show="!sending">{{ __('heirs.claim.send') }}</span>
                <span x-show="sending" x-cloak>{{ __('heirs.claim.sending') }}</span>
            </button>
        </form>
    @endif
</section>
