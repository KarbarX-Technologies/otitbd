@php
    use App\Support\Money;
    use App\Support\Phone;

    $locale = app()->getLocale();
    $hint = 'text-meta leading-[1.6] text-muted';
    $error = 'text-meta leading-[1.6] text-gold';
    $field = 'h-11 w-32 rounded-field border border-field bg-surface-raised px-3 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $outline = 'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-button border border-sage-mid px-4 text-ui text-sage hover:bg-sage-tint';
    $quiet = 'min-h-11 cursor-pointer text-ui text-muted underline underline-offset-4 hover:text-ink';
    $pageLink = 'font-medium text-sage underline decoration-sage-mid underline-offset-4 hover:decoration-sage';
    $taka = fn (int $paisa): string => __('ledger.taka', ['amount' => Money::taka($paisa)]);
@endphp
<div class="flex flex-col gap-8">
    <p class="max-w-[60ch] leading-[1.7]">{{ __('admin.contributions.intro') }}</p>

    <section class="flex flex-col gap-3" aria-labelledby="gifts-pending-heading">
        <h2 id="gifts-pending-heading" class="font-serif text-lg font-medium text-ink">@digits(__('admin.contributions.pending_heading', ['count' => $pending->count()]))</h2>
        @if ($pending->isEmpty())
            <p class="{{ $hint }}">{{ __('admin.contributions.pending_empty') }}</p>
        @else
            <ul class="flex flex-col gap-3">
                @foreach ($pending as $gift)
                    <li wire:key="gift-{{ $gift->id }}" class="flex flex-col gap-3 rounded-card border border-line bg-surface p-4">
                        <dl class="grid gap-x-6 gap-y-2 text-meta md:grid-cols-2">
                            <div><dt class="text-muted">{{ __('admin.contributions.amount') }}</dt><dd class="font-serif text-xl text-ink tabular-nums">@digits($taka($gift->amount_paisa))</dd></div>
                            <div><dt class="text-muted">{{ __('contribute.'.$gift->method->value) }} · {{ __('admin.contributions.transaction') }}</dt><dd class="font-mono text-ui text-ink">{{ $gift->transaction_id }}</dd></div>
                            @if ($gift->sender_phone !== null)
                                <div><dt class="text-muted">{{ __('contribute.sender_phone') }}</dt><dd class="text-ui text-ink">@digits(Phone::local($gift->sender_phone))</dd></div>
                            @endif
                            <div><dt class="text-muted">{{ __('admin.contributions.sent_at') }}</dt><dd class="text-ui text-ink">@digits($gift->created_at->timezone(config('app.display_timezone'))->locale($locale)->translatedFormat('j F Y, g:i A'))</dd></div>
                            <div><dt class="text-muted">{{ __('admin.contributions.for') }}</dt><dd class="text-ui text-ink">
                                @if ($gift->memorial !== null)
                                    <a href="{{ route('admin.memorials.edit', $gift->memorial) }}" class="{{ $pageLink }}">{{ $gift->memorial->name }}</a>
                                @else
                                    {{ __('ledger.general_fund') }}
                                @endif
                            </dd></div>
                            @if ($gift->donor_name !== null)
                                <div><dt class="text-muted">{{ __('admin.contributions.donor') }}</dt><dd class="text-ui text-ink">{{ $gift->donor_name }} <span class="text-muted">({{ $gift->show_name ? __('admin.contributions.name_shown') : __('admin.contributions.name_hidden') }})</span></dd></div>
                            @endif
                            @if ($gift->receipt_uploaded_at !== null)
                                <div><dt class="text-muted">{{ __('contribute.receipt') }}</dt><dd><a href="{{ route('admin.contributions.receipt', $gift) }}" target="_blank" rel="noopener" class="{{ $pageLink }} text-ui">{{ __('admin.contributions.open_receipt') }}</a></dd></div>
                            @endif
                        </dl>

                        <div class="flex flex-col gap-1.5">
                            <label for="amount-{{ $gift->id }}" class="text-label font-medium text-ink">{{ __('admin.contributions.amount_seen') }}</label>
                            <input id="amount-{{ $gift->id }}" type="text" inputmode="decimal" wire:model="amounts.{{ $gift->id }}" class="{{ $field }}"
                                @error('amounts.'.$gift->id) aria-invalid="true" @enderror>
                            <p class="{{ $hint }}">{{ __('admin.contributions.amount_hint') }}</p>
                            @error('amounts.'.$gift->id) <p class="{{ $error }}">{{ $message }}</p> @enderror
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <label for="fee-{{ $gift->id }}" class="text-label font-medium text-ink">{{ __('admin.contributions.fee') }}</label>
                            <input id="fee-{{ $gift->id }}" type="text" inputmode="decimal" wire:model="fees.{{ $gift->id }}" class="{{ $field }}"
                                @error('fees.'.$gift->id) aria-invalid="true" @enderror>
                            <p class="{{ $hint }}">{{ __('admin.contributions.fee_hint') }}</p>
                            @error('fees.'.$gift->id) <p class="{{ $error }}">{{ $message }}</p> @enderror
                        </div>

                        @if ($gift->memorial !== null)
                            <div class="flex flex-col gap-1.5">
                                <label for="funded-{{ $gift->id }}" class="text-label font-medium text-ink">{{ __('admin.contributions.funded_until') }}</label>
                                <input id="funded-{{ $gift->id }}" type="text" inputmode="numeric" maxlength="4" wire:model="fundedUntil.{{ $gift->id }}" class="{{ $field }}"
                                    @error('fundedUntil.'.$gift->id) aria-invalid="true" @enderror>
                                <p class="{{ $hint }}">{{ __('admin.contributions.funded_hint') }}</p>
                                @error('fundedUntil.'.$gift->id) <p class="{{ $error }}">@digits($message)</p> @enderror
                            </div>
                        @endif

                        <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                            <button type="button" wire:click="approve({{ $gift->id }})" class="{{ $outline }}">{{ __('admin.contributions.approve') }}</button>
                            <button type="button" wire:click="decline({{ $gift->id }})" wire:confirm="{{ __('admin.contributions.decline_confirm') }}" class="{{ $quiet }}">{{ __('admin.contributions.decline') }}</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($decided->isNotEmpty())
        <section class="flex flex-col gap-3" aria-labelledby="gifts-decided-heading">
            <h2 id="gifts-decided-heading" class="font-serif text-lg font-medium text-ink">{{ __('admin.contributions.decided_heading') }}</h2>
            <x-admin.table>
                <thead>
                    <tr>
                        <th scope="col">{{ __('ledger.col_date') }}</th>
                        <th scope="col" class="text-right">{{ __('admin.contributions.amount') }}</th>
                        <th scope="col">{{ __('admin.contributions.transaction') }}</th>
                        <th scope="col">{{ __('admin.contributions.for') }}</th>
                        <th scope="col">{{ __('admin.contributions.status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($decided as $gift)
                        <tr wire:key="decided-{{ $gift->id }}">
                            <td class="whitespace-nowrap">@digits($gift->decided_at?->timezone(config('app.display_timezone'))->locale($locale)->translatedFormat('j F Y'))</td>
                            <td class="text-right whitespace-nowrap">@digits($taka($gift->amount_paisa))</td>
                            <td class="font-mono">{{ $gift->transaction_id }}</td>
                            <td>{{ $gift->memorial?->name ?? __('ledger.general_fund') }}</td>
                            <td class="whitespace-nowrap">{{ __('admin.contributions.status_'.$gift->status->value) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.table>
        </section>
    @endif
</div>
