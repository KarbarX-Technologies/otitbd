@php
    $stats = [
        'admin.stats.users' => $users,
        'admin.stats.memorials' => $memorials,
        'admin.stats.sms_today' => $smsToday,
        'admin.stats.sms_cost_month' => __('admin.taka', ['amount' => number_format($smsCostMonthPaisa / 100, 2)]),
    ];
@endphp
<x-admin.shell :title="__('admin.nav.dashboard')">
    <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-card border border-line bg-line md:grid-cols-4">
        @foreach ($stats as $label => $value)
            <div class="flex flex-col-reverse gap-1 bg-surface p-4 md:p-5">
                <dt class="text-label text-muted">{{ __($label) }}</dt>
                <dd class="font-serif text-display leading-tight text-ink tabular-nums">@digits($value)</dd>
            </div>
        @endforeach
    </dl>

    @if ($waitingMessages > 0)
        <a href="{{ route('admin.messages') }}" class="self-start text-ui font-medium text-gold underline underline-offset-4">@digits(trans_choice('admin.messages.waiting_link', $waitingMessages, ['count' => $waitingMessages]))</a>
    @endif

    @if ($waitingGifts > 0)
        <a href="{{ route('admin.contributions') }}" class="self-start text-ui font-medium text-gold underline underline-offset-4">@digits(trans_choice('admin.contributions.waiting_link', $waitingGifts, ['count' => $waitingGifts]))</a>
    @endif
</x-admin.shell>
