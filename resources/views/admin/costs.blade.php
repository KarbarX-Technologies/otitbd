@php
    use App\Support\Money;
@endphp
<x-admin.shell :title="__('admin.nav.costs')">
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <a href="{{ route('ledger') }}" class="inline-flex min-h-11 items-center self-start text-ui font-medium underline decoration-sage-mid underline-offset-5">{{ __('admin.cost.public_link') }}</a>
        <a href="{{ route('admin.costs.create') }}" class="inline-flex min-h-11 items-center self-start rounded-button bg-sage px-5 text-ui font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised md:self-auto">{{ __('admin.cost.new') }}</a>
    </div>

    <section class="flex flex-col gap-3" aria-labelledby="recurring-heading">
        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
            <h2 id="recurring-heading" class="text-2xl">{{ __('admin.recurring.heading') }}</h2>
            <a href="{{ route('admin.costs.recurring.create') }}" class="inline-flex min-h-11 items-center self-start rounded-button border border-line px-4 text-ui font-medium hover:border-sage-mid md:self-auto">{{ __('admin.recurring.new') }}</a>
        </div>
        <p class="text-meta text-muted">{{ __('admin.recurring.intro') }}</p>

        <x-admin.table :empty="$recurringCosts->isEmpty()">
            <thead>
                <tr>
                    <th scope="col">{{ __('ledger.col_category') }}</th>
                    <th scope="col" class="text-right">{{ __('ledger.col_amount') }}</th>
                    <th scope="col">{{ __('admin.recurring.every') }}</th>
                    <th scope="col">{{ __('admin.recurring.next_due_on') }}</th>
                    <th scope="col">{{ __('ledger.col_note') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('admin.col.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($recurringCosts as $bill)
                    <tr>
                        <td class="whitespace-nowrap text-ink">{{ __('ledger.category.'.$bill->category->value) }}</td>
                        <td class="text-right whitespace-nowrap">@digits(__('admin.taka', ['amount' => Money::taka($bill->amount_paisa)]))</td>
                        <td class="whitespace-nowrap">{{ __('admin.recurring.repeat.'.$bill->every->value) }}</td>
                        <td class="whitespace-nowrap">@digits($bill->next_due_on->toDateString())</td>
                        <td>{{ $bill->note }}</td>
                        <td class="whitespace-nowrap text-right">
                            <a href="{{ route('admin.costs.recurring.edit', $bill) }}" class="inline-flex min-h-11 items-center px-2 text-meta font-medium">{{ __('admin.memorial.edit') }}</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-admin.table>
    </section>

    <h2 class="text-2xl">{{ __('admin.recurring.entries_heading') }}</h2>
    <x-admin.table :empty="$costs->isEmpty()">
        <thead>
            <tr>
                <th scope="col">{{ __('ledger.col_date') }}</th>
                <th scope="col">{{ __('ledger.col_category') }}</th>
                <th scope="col" class="text-right">{{ __('ledger.col_amount') }}</th>
                <th scope="col">{{ __('ledger.col_note') }}</th>
                <th scope="col"><span class="sr-only">{{ __('admin.col.actions') }}</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($costs as $cost)
                <tr>
                    <td class="whitespace-nowrap">@digits($cost->spent_on->toDateString())</td>
                    <td class="whitespace-nowrap text-ink">{{ __('ledger.category.'.$cost->category->value) }}</td>
                    <td class="text-right whitespace-nowrap">@digits(__('admin.taka', ['amount' => Money::taka($cost->amount_paisa)]))</td>
                    <td>{{ $cost->note }}</td>
                    <td class="whitespace-nowrap text-right">
                        <a href="{{ route('admin.costs.edit', $cost) }}" class="inline-flex min-h-11 items-center px-2 text-meta font-medium">{{ __('admin.memorial.edit') }}</a>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </x-admin.table>

    <x-admin.pager :paginator="$costs" />
</x-admin.shell>
