@props(['title'])
@php
    $waiting = [
        'admin.messages' => \App\Livewire\Admin\MessageQueue::query()->pending()->count(),
        'admin.death-reports' => \App\Livewire\Admin\DeathReportQueue::waitingCount(),
        'admin.transfers' => \App\Livewire\Admin\TransferQueue::waitingCount(),
        'admin.contributions' => \App\Livewire\Admin\ContributionQueue::waitingCount(),
    ];
    $links = [
        'admin.dashboard' => 'admin.nav.dashboard',
        'admin.users.index' => 'admin.nav.users',
        'admin.memorials.*' => 'admin.nav.memorials',
        'admin.messages' => 'admin.nav.messages',
        'admin.death-reports' => 'admin.nav.death_reports',
        'admin.transfers' => 'admin.nav.transfers',
        'admin.contributions' => 'admin.nav.contributions',
        'admin.costs.*' => 'admin.nav.costs',
        'admin.otp' => 'admin.nav.otp',
        'admin.sms-log' => 'admin.nav.sms_log',
        'admin.integrations' => 'admin.nav.integrations',
        'admin.backups' => 'admin.nav.backups',
        'admin.settings' => 'admin.nav.settings',
    ];
@endphp
<x-layouts.app :title="$title.' · '.__('admin.title')" :noindex="true" mood="off">
    <div class="flex grow justify-center px-5 pt-4 pb-16 md:px-10 md:pt-8">
        <div class="flex w-full max-w-280 min-w-0 flex-col gap-6">
            <nav aria-label="{{ __('admin.menu') }}" class="relative -mx-5 overflow-x-auto px-5 md:mx-0 md:px-0">
                <ul class="flex gap-1.5 border-b border-line">
                    @foreach ($links as $route => $label)
                        @php($isCurrent = request()->routeIs($route))
                        <li>
                            <a href="{{ route(str_replace('*', 'index', $route)) }}" @if ($isCurrent) aria-current="page" @endif
                                @class(['-mb-px inline-flex min-h-11 items-center border-b-2 px-3 text-ui whitespace-nowrap', 'border-sage font-medium text-ink' => $isCurrent, 'border-transparent text-muted hover:text-sage' => ! $isCurrent])>{{ __($label) }}@if (($waiting[$route] ?? 0) > 0)<span class="ms-1.5 rounded-full bg-gold-tint px-2 py-0.5 text-label text-gold">@digits($waiting[$route])<span class="sr-only"> {{ __('admin.messages.waiting_sr') }}</span></span>@endif</a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <h1 class="text-display">{{ $title }}</h1>

            @if (session('status'))
                <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">@digits(session('status'))</p>
            @endif

            {{ $slot }}
        </div>
    </div>
</x-layouts.app>
