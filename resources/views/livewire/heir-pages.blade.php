@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $hint = 'text-meta leading-[1.6] text-muted';
    $primary = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-ui font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70 md:w-auto';
    $outline = 'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-button border border-sage-mid px-4 text-ui text-sage hover:bg-sage-tint';
    $quiet = 'min-h-11 cursor-pointer text-ui text-muted underline underline-offset-4 hover:text-ink';
@endphp
<div class="flex flex-col gap-8">
    @if (session('status'))
        <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ session('status') }}</p>
    @endif

    @if ($pages->isEmpty())
        <p class="rounded-card border border-line bg-surface p-5 leading-[1.7]">{{ __('heirs.report.none') }}</p>
    @else
        <ul class="flex flex-col gap-4">
            @foreach ($pages as $page)
                <li wire:key="page-{{ $page->id }}" class="flex flex-col gap-4 rounded-card border border-line bg-surface p-5">
                    <div class="flex flex-col gap-1">
                        <span class="font-serif text-lg font-medium text-ink">{{ $page->name }}</span>
                        @if ($page->owner_id === $userId)
                            <span class="{{ $hint }}">{{ __('heirs.report.own_page') }}</span>
                        @endif
                    </div>

                    @if ($page->has_pending_report)
                        <p class="leading-[1.7] text-ink">{{ __('heirs.report.waiting') }}</p>
                    @elseif ($reportingId === $page->id)
                        <form wire:submit="submit" novalidate class="flex flex-col gap-5">
                            <fieldset class="flex min-w-0 flex-col gap-2">
                                <legend class="{{ $label }} mb-2">{{ __('heirs.report.date') }}</legend>
                                <div class="grid grid-cols-2 gap-2.5">
                                    <div class="relative">
                                        <select wire:model.live="deathPrecision" aria-label="{{ __('heirs.report.date') }}" class="{{ $field }} cursor-pointer appearance-none pr-9">
                                            @foreach (__('admin.memorial.precision') as $value => $text)
                                                @continue($value === '')
                                                <option value="{{ $value }}">{{ $text }}</option>
                                            @endforeach
                                        </select>
                                        <x-icon name="chevron-down" class="pointer-events-none absolute top-3.75 right-3 size-4.5 text-muted" />
                                    </div>
                                    @if ($deathPrecision === 'day')
                                        <input type="date" wire:model="deathValue" max="{{ now(config('app.display_timezone'))->format('Y-m-d') }}" aria-label="{{ __('admin.memorial.date') }}" class="{{ $field }}"
                                            @error('deathValue') aria-invalid="true" aria-describedby="death-error" @enderror>
                                    @else
                                        <input type="text" inputmode="numeric" maxlength="4" wire:model="deathValue" aria-label="{{ __('admin.memorial.year') }}" placeholder="@digits('2026')" class="{{ $field }}"
                                            @error('deathValue') aria-invalid="true" aria-describedby="death-error" @enderror>
                                    @endif
                                </div>
                                @error('deathPrecision') <p class="{{ $error }}">{{ $message }}</p> @enderror
                                @error('deathValue') <p id="death-error" class="{{ $error }}">{{ $message }}</p> @enderror
                            </fieldset>
                            <div class="flex flex-col gap-2">
                                <label for="report-note" class="{{ $label }}">{{ __('heirs.report.note') }}</label>
                                <textarea id="report-note" wire:model="note" rows="4" aria-describedby="report-note-hint"
                                    class="w-full rounded-field border border-field bg-surface-raised px-3.5 py-3 text-ui leading-[1.75] text-ink hover:border-sage-mid aria-invalid:border-gold"
                                    @error('note') aria-invalid="true" @enderror></textarea>
                                <p id="report-note-hint" class="{{ $hint }}">{{ __('heirs.report.note_hint') }}</p>
                                @error('note') <p class="{{ $error }}">{{ $message }}</p> @enderror
                            </div>
                            <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
                                <button type="submit" wire:loading.attr="disabled" class="{{ $primary }}">{{ __('heirs.report.send') }}</button>
                                <button type="button" wire:click="cancel" class="{{ $quiet }}">{{ __('heirs.report.cancel') }}</button>
                            </div>
                        </form>
                    @else
                        <button type="button" wire:click="open({{ $page->id }})" class="{{ $outline }} self-start">{{ __('heirs.report.start') }}</button>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($decided->isNotEmpty())
        <section class="flex flex-col gap-3" aria-labelledby="decided-heading">
            <h2 id="decided-heading" class="font-serif text-lg font-medium text-ink">{{ __('heirs.report.decided_heading') }}</h2>
            <ul class="flex flex-col divide-y divide-line border-y border-line">
                @foreach ($decided as $report)
                    <li wire:key="decided-{{ $report->id }}" class="flex flex-col gap-1 py-3">
                        <span class="text-ui font-medium text-ink">{{ $report->memorial->name }}</span>
                        @if ($report->status === \App\Enums\DeathReportStatus::Approved)
                            <span class="text-meta text-ink">{{ __('heirs.report.approved') }}
                                @if ($report->memorial->owner_id === $userId)
                                    <a href="{{ route('memorials.edit', $report->memorial) }}" class="font-medium text-sage underline underline-offset-4">{{ __('heirs.report.open_page') }}</a>
                                @endif
                            </span>
                        @else
                            <span class="text-meta text-muted">{{ __('heirs.report.declined') }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
