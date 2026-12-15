@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $hint = 'text-meta leading-[1.6] text-muted';
    $quiet = 'min-h-11 cursor-pointer text-ui text-muted underline underline-offset-4 hover:text-ink';
    $text = [
        'tooMany' => __('contribute.receipt_one'),
        'badType' => __('heirs.claim.file_type'),
        'tooBig' => __('heirs.claim.file_big', ['mb' => \App\Support\ClaimFiles::MAX_BYTES / 1024 / 1024]),
    ];
@endphp
<div class="flex flex-col gap-8">
    {{-- Where to send it --}}
    <section aria-labelledby="how-heading" class="flex flex-col gap-4">
        <h2 id="how-heading" class="text-2xl">{{ __('contribute.how_heading') }}</h2>
        @if ($bkashNumber === null && $bankDetails === null)
            <p class="rounded-card border border-line bg-surface p-5 leading-[1.7]">{{ __('contribute.no_details') }}</p>
        @else
            <div class="grid gap-4 md:grid-cols-2">
                @if ($bkashNumber !== null)
                    <div class="flex flex-col gap-1 rounded-card border border-line bg-surface p-5">
                        <p class="text-meta text-muted">{{ __('contribute.bkash') }} · {{ __('contribute.bkash_type.'.$bkashType) }}</p>
                        <p class="font-serif text-2xl text-ink tabular-nums">@digits($bkashNumber)</p>
                        <p class="text-meta leading-[1.6] text-muted">{{ __('contribute.bkash_how.'.$bkashType) }}</p>
                    </div>
                @endif
                @if ($bankDetails !== null)
                    <div class="flex flex-col gap-1 rounded-card border border-line bg-surface p-5">
                        <p class="text-meta text-muted">{{ __('contribute.bank') }}</p>
                        <p class="leading-[1.7] whitespace-pre-line text-ink">@digits($bankDetails)</p>
                    </div>
                @endif
            </div>
        @endif
    </section>

    {{-- Tell us what was sent --}}
    <section aria-labelledby="report-heading" class="flex flex-col gap-5 border-t border-line pt-8">
        <div class="flex flex-col gap-2">
            <h2 id="report-heading" class="text-2xl">{{ __('contribute.report_heading') }}</h2>
            <p class="max-w-[60ch] leading-[1.7]">{{ __('contribute.report_intro') }}</p>
        </div>

        <p class="rounded-field border border-line bg-surface px-4 py-3 text-meta text-ink">
            @if ($memorial !== null)
                {{ __('contribute.for_page', ['name' => $memorial->name]) }}
            @else
                {{ __('contribute.for_general') }}
            @endif
        </p>

        <form x-data="claimUpload({{ Js::from($text) }}, 1, {{ \App\Support\ClaimFiles::MAX_BYTES }}, {{ Js::from(\App\Support\ClaimFiles::TYPES) }}, 'submitGift')"
            x-on:submit.prevent="send" novalidate class="flex flex-col gap-5">
            <fieldset class="flex flex-col gap-2">
                <legend class="{{ $label }} mb-2">{{ __('contribute.method') }}</legend>
                <div class="flex flex-wrap gap-2.5">
                    @foreach (['bkash', 'bank'] as $option)
                        <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-field border border-field bg-surface-raised px-4 text-ui text-ink has-checked:border-sage has-checked:bg-sage-tint">
                            <input type="radio" wire:model.live="method" value="{{ $option }}" class="accent-sage">
                            {{ __('contribute.'.$option) }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="grid gap-5 md:grid-cols-2">
                @if ($method === 'bkash')
                    <div class="flex flex-col gap-2">
                        <label for="gift-phone" class="{{ $label }}">{{ __('contribute.sender_phone') }}</label>
                        <input id="gift-phone" type="tel" inputmode="tel" wire:model="senderPhone" autocomplete="tel" placeholder="@digits('01XXXXXXXXX')" class="{{ $field }}"
                            @error('senderPhone') aria-invalid="true" aria-describedby="gift-phone-error" @enderror>
                        @error('senderPhone') <p id="gift-phone-error" class="{{ $error }}">{{ $message }}</p> @enderror
                    </div>
                @endif
                <div class="flex flex-col gap-2">
                    <label for="gift-amount" class="{{ $label }}">{{ __('contribute.amount') }}</label>
                    <input id="gift-amount" type="text" inputmode="decimal" wire:model="amount" autocomplete="off" placeholder="@digits('500')" class="{{ $field }}"
                        @error('amount') aria-invalid="true" aria-describedby="gift-amount-error" @enderror>
                    @error('amount') <p id="gift-amount-error" class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex flex-col gap-2">
                <label for="gift-trx" class="{{ $label }}">{{ $method === 'bkash' ? __('contribute.transaction_bkash') : __('contribute.transaction_bank') }}</label>
                <input id="gift-trx" type="text" wire:model="transactionId" autocomplete="off" autocapitalize="characters" spellcheck="false" class="{{ $field }}"
                    @error('transactionId') aria-invalid="true" aria-describedby="gift-trx-error" @enderror>
                @error('transactionId') <p id="gift-trx-error" class="{{ $error }}">{{ $message }}</p> @enderror
            </div>

            <div class="flex flex-col gap-2">
                <label for="gift-name" class="{{ $label }}">{{ __('contribute.donor_name') }}</label>
                <input id="gift-name" type="text" wire:model="donorName" autocomplete="name" class="{{ $field }}"
                    @error('donorName') aria-invalid="true" @enderror>
                @error('donorName') <p class="{{ $error }}">{{ $message }}</p> @enderror
                <label class="inline-flex min-h-11 cursor-pointer items-center gap-2.5 text-ui text-ink">
                    <input type="checkbox" wire:model="showName" class="size-5 accent-sage">
                    {{ __('contribute.show_name') }}
                </label>
            </div>

            @if ($filesOffered)
                <div class="flex flex-col gap-2">
                    <span class="{{ $label }}">{{ __('contribute.receipt') }}</span>
                    <p class="{{ $hint }}">@digits(__('contribute.receipt_hint', ['mb' => \App\Support\ClaimFiles::MAX_BYTES / 1024 / 1024]))</p>
                    <ul class="flex flex-col gap-1.5" x-show="files.length">
                        <template x-for="(item, index) in files" :key="item.key">
                            <li class="flex items-center justify-between gap-3 text-meta text-ink">
                                <span class="min-w-0 truncate" x-text="item.file.name"></span>
                                <span x-show="sending" class="text-muted" x-text="item.percent + '%'"></span>
                                <button type="button" x-show="!sending" x-on:click="drop(index)" class="{{ $quiet }} shrink-0">{{ __('heirs.remove') }}</button>
                            </li>
                        </template>
                    </ul>
                    <label x-show="files.length < 1" class="inline-flex min-h-11 cursor-pointer items-center justify-center self-start rounded-button border border-sage-mid px-4 text-ui text-sage hover:bg-sage-tint">
                        {{ __('contribute.add_receipt') }}
                        <input type="file" accept="{{ implode(',', \App\Support\ClaimFiles::TYPES) }}" x-on:change="pick" class="sr-only">
                    </label>
                    <p x-show="problem" x-text="problem" class="{{ $error }}" role="alert"></p>
                </div>
            @endif

            @error('limit') <p class="{{ $error }}" role="alert">{{ $message }}</p> @enderror

            <button type="submit" x-bind:disabled="sending"
                class="inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-ui font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70 md:w-auto md:self-start">
                <span x-show="!sending">{{ __('contribute.send') }}</span>
                <span x-show="sending" x-cloak>{{ __('contribute.sending') }}</span>
            </button>
        </form>
    </section>
</div>
