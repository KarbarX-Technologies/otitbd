@php
    use App\Support\Money;

    $locale = app()->getLocale();
    $taka = fn (int $paisa): string => __('ledger.taka', ['amount' => Money::taka($paisa)]);
@endphp
<x-layouts.app :title="__('ledger.title')">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-190 min-w-0 flex-col gap-10">
            <div class="flex flex-col gap-2">
                <h1 class="font-serif text-[28px] leading-normal font-medium text-ink md:text-4xl">{{ __('ledger.title') }}</h1>
                <p class="max-w-[60ch] leading-[1.7]">{{ __('ledger.intro') }}</p>
            </div>

            {{-- Headline figures --}}
            <dl class="grid gap-4 md:grid-cols-3">
                <div class="flex flex-col gap-1 rounded-card border border-line bg-surface p-5">
                    <dt class="text-meta text-muted">@digits(__('ledger.year_total', ['year' => $year]))</dt>
                    <dd class="font-serif text-2xl text-ink tabular-nums">@digits($taka($yearTotalPaisa))</dd>
                </div>
                <div class="flex flex-col gap-1 rounded-card border border-line bg-surface p-5">
                    <dt class="text-meta text-muted">{{ __('ledger.all_time_total') }}</dt>
                    <dd class="font-serif text-2xl text-ink tabular-nums">@digits($taka($allTimeTotalPaisa))</dd>
                </div>
                <div class="flex flex-col gap-1 rounded-card border border-sage-mid bg-sage-tint p-5">
                    <dt class="text-meta text-ink">@digits(__('ledger.per_memorial', ['year' => $year]))</dt>
                    @if ($costPerMemorialPaisa !== null)
                        <dd class="font-serif text-2xl text-ink tabular-nums">@digits($taka($costPerMemorialPaisa))</dd>
                        <dd class="text-meta text-muted">@digits(__('ledger.per_memorial_note', ['count' => $memorialCount]))</dd>
                    @else
                        <dd class="text-meta text-muted">{{ __('ledger.per_memorial_none') }}</dd>
                    @endif
                </div>
            </dl>

            {{-- By category --}}
            <section aria-labelledby="by-category" class="flex flex-col gap-4">
                <h2 id="by-category" class="text-2xl">{{ __('ledger.by_category') }}</h2>
                <x-admin.table>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('ledger.col_category') }}</th>
                            <th scope="col" class="text-right">@digits(__('ledger.col_year', ['year' => $year]))</th>
                            <th scope="col" class="text-right">{{ __('ledger.col_all') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td class="text-ink">{{ __('ledger.category.'.$row['key']) }}</td>
                                <td class="text-right whitespace-nowrap">@digits($taka($row['year']))</td>
                                <td class="text-right whitespace-nowrap">@digits($taka($row['all']))</td>
                            </tr>
                        @endforeach
                        <tr class="font-medium text-ink">
                            <td>{{ __('ledger.col_total') }}</td>
                            <td class="text-right whitespace-nowrap">@digits($taka($yearTotalPaisa))</td>
                            <td class="text-right whitespace-nowrap">@digits($taka($allTimeTotalPaisa))</td>
                        </tr>
                    </tbody>
                </x-admin.table>
                <p class="text-meta text-muted">{{ __('ledger.sms_note') }}</p>
            </section>

            {{-- Every entry --}}
            <section aria-labelledby="entries" class="flex flex-col gap-4">
                <h2 id="entries" class="text-2xl">{{ __('ledger.entries') }}</h2>
                @if ($costs->isEmpty())
                    <p class="rounded-card border border-line bg-surface p-5 leading-[1.7]">{{ __('ledger.empty') }}</p>
                @else
                    <x-admin.table>
                        <thead>
                            <tr>
                                <th scope="col">{{ __('ledger.col_date') }}</th>
                                <th scope="col">{{ __('ledger.col_category') }}</th>
                                <th scope="col" class="text-right">{{ __('ledger.col_amount') }}</th>
                                <th scope="col">{{ __('ledger.col_note') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($costs as $cost)
                                <tr>
                                    <td class="whitespace-nowrap"><time datetime="{{ $cost->spent_on->toDateString() }}">@digits($cost->spent_on->locale($locale)->translatedFormat('j F Y'))</time></td>
                                    <td class="whitespace-nowrap text-ink">{{ __('ledger.category.'.$cost->category->value) }}</td>
                                    <td class="text-right whitespace-nowrap">@digits($taka($cost->amount_paisa))</td>
                                    <td>{{ $cost->note }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-admin.table>
                    <x-admin.pager :paginator="$costs" />
                @endif
            </section>
        </div>
    </div>
</x-layouts.app>
