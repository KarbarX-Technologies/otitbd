@php
    $hint = 'text-meta leading-[1.6] text-muted';
    $outline = 'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-button border border-sage-mid px-4 text-ui text-sage hover:bg-sage-tint';
    $quiet = 'min-h-11 cursor-pointer text-ui text-muted underline underline-offset-4 hover:text-ink';
    $pageLink = 'text-ui font-medium text-sage underline decoration-sage-mid underline-offset-4 hover:decoration-sage';
@endphp
<div class="flex flex-col gap-8">
    <p class="max-w-[60ch] leading-[1.7]">{{ __('admin.death_reports.intro') }}</p>

    <section class="flex flex-col gap-3" aria-labelledby="pending-reports">
        <h2 id="pending-reports" class="font-serif text-lg font-medium text-ink">@digits(__('admin.death_reports.pending_heading', ['count' => $pending->count()]))</h2>
        @if ($pending->isEmpty())
            <p class="{{ $hint }}">{{ __('admin.death_reports.empty') }}</p>
        @else
            <ul class="flex flex-col gap-3">
                @foreach ($pending as $report)
                    @php
                        $reporter = $report->reporter;
                        $isOwnAccount = $reporter !== null && $report->memorial !== null && $reporter->id === $report->memorial->subject_user_id;
                        $heirNote = $reporter?->phone !== null ? $heirNotes->get($report->memorial_id.'|'.$reporter->phone) : null;
                        $suggestion = $suggested->get($report->id);
                    @endphp
                    <li wire:key="report-{{ $report->id }}" class="flex flex-col gap-3 rounded-card border border-line bg-surface p-4">
                        @if ($report->is_claim)
                            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                <span class="rounded-full bg-gold-tint px-2 py-0.5 text-label text-gold">{{ __('admin.death_reports.claim_badge') }}</span>
                                <span class="text-ui font-medium text-ink">{{ $report->claimed_name }}</span>
                                <span class="text-meta text-muted">@digits(\App\Support\Phone::local((string) $report->claimed_phone))</span>
                            </div>
                        @else
                            <a href="{{ route('admin.memorials.edit', $report->memorial) }}" class="{{ $pageLink }} self-start">{{ $report->memorial->name }}</a>
                        @endif
                        <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-meta">
                            <dt class="text-muted">{{ __('admin.death_reports.reporter') }}</dt>
                            <dd class="text-ink">
                                @if ($reporter?->phone)
                                    @digits(\App\Support\Phone::local($reporter->phone))
                                @else
                                    {{ __('admin.death_reports.reporter_gone') }}
                                @endif
                                @if ($report->relation)
                                    · {{ $report->relation }}
                                @endif
                                @if ($isOwnAccount)
                                    · {{ __('admin.death_reports.own_account') }}
                                @elseif ($heirNote !== null)
                                    · {{ $heirNote !== '' ? $heirNote : __('admin.death_reports.named_heir') }}
                                @endif
                            </dd>
                            <dt class="text-muted">{{ __('admin.death_reports.date') }}</dt>
                            <dd class="text-ink">@digits($report->deathDateText())</dd>
                            <dt class="text-muted">{{ __('admin.death_reports.sent') }}</dt>
                            <dd class="text-ink">@digits($report->created_at->timezone(config('app.display_timezone'))->locale(app()->getLocale())->translatedFormat('j F Y'))</dd>
                        </dl>
                        @if ($report->note)
                            <p class="max-w-[70ch] leading-[1.8] break-words">{!! nl2br(e($report->note), false) !!}</p>
                        @endif
                        @if ($report->files->isNotEmpty())
                            <ul class="flex flex-col gap-1">
                                @foreach ($report->files as $file)
                                    <li><a href="{{ route('admin.death-reports.file', $file) }}" target="_blank" rel="noopener noreferrer" class="{{ $pageLink }}">{{ $file->name }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($report->is_claim)
                            <div class="flex flex-col gap-2">
                                @if ($suggestion)
                                    <p class="text-meta text-ink">{{ __('admin.death_reports.suggested') }}
                                        <a href="{{ route('admin.memorials.edit', $suggestion) }}" class="{{ $pageLink }}">{{ $suggestion->name }}</a></p>
                                @else
                                    <p class="text-meta text-muted">{{ __('admin.death_reports.no_match') }}</p>
                                @endif
                                <label for="page-for-{{ $report->id }}" class="text-label text-muted">{{ __('admin.death_reports.page_link') }}</label>
                                <input id="page-for-{{ $report->id }}" type="text" wire:model="pageFor.{{ $report->id }}" autocomplete="off"
                                    class="h-11 w-full max-w-120 rounded-field border border-field bg-surface-raised px-3 text-meta text-ink"
                                    @error('pageFor.'.$report->id) aria-invalid="true" @enderror>
                                @error('pageFor.'.$report->id) <p class="text-meta text-gold">{{ $message }}</p> @enderror
                            </div>
                        @endif
                        <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                            <button type="button" wire:click="approve({{ $report->id }})" wire:confirm="{{ __('admin.death_reports.approve_confirm') }}" class="{{ $outline }}">{{ __('admin.death_reports.approve') }}</button>
                            <button type="button" wire:click="decline({{ $report->id }})" wire:confirm="{{ __('admin.death_reports.decline_confirm') }}" class="{{ $quiet }}">{{ __('admin.death_reports.decline') }}</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($decided->isNotEmpty())
        <section class="flex flex-col gap-3" aria-labelledby="decided-reports">
            <h2 id="decided-reports" class="font-serif text-lg font-medium text-ink">{{ __('admin.death_reports.decided_heading') }}</h2>
            <ul class="flex flex-col divide-y divide-line border-y border-line">
                @foreach ($decided as $report)
                    <li wire:key="decided-{{ $report->id }}" class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-3">
                        @if ($report->memorial)
                            <a href="{{ route('admin.memorials.edit', $report->memorial) }}" class="{{ $pageLink }}">{{ $report->personName() }}</a>
                        @else
                            <span class="text-ui text-ink">{{ $report->personName() }}</span>
                        @endif
                        <span class="text-meta text-muted">{{ __('admin.death_reports.status.'.$report->status->value) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
