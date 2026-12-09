<header class="flex justify-center px-5 py-3 md:px-10 md:py-4.5">
    <div class="flex w-full max-w-280 items-center justify-between gap-2.5">
        <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center gap-2.5 text-sage">
            <x-logo class="h-[35px] w-8" />
            <span lang="en" class="font-serif text-[21px] leading-[1.4] font-medium tracking-[0.01em] whitespace-nowrap md:text-2xl">OtitBD</span>
        </a>

        <nav aria-label="{{ __('site.main_menu') }}" class="flex items-center gap-2 md:gap-6">
            <div role="group" aria-label="{{ __('site.language') }}" class="flex items-center gap-0.5 text-label">
                @foreach (__('site.languages') as $code => $label)
                    @if (! $loop->first)
                        <span aria-hidden="true" class="text-muted">/</span>
                    @endif
                    @php($isCurrent = app()->getLocale() === $code)
                    <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}" hreflang="{{ $code }}" @if ($isCurrent) aria-current="true" @endif
                        @class(['inline-flex min-h-11 min-w-11 items-center justify-center px-1', 'font-semibold text-ink' => $isCurrent, 'text-muted' => ! $isCurrent])>{{ $label }}</a>
                @endforeach
            </div>

            @can('admin')
                <a href="{{ route('admin.dashboard') }}" class="hidden min-h-11 items-center px-1 text-meta font-medium whitespace-nowrap md:inline-flex">{{ __('admin.title') }}</a>
            @endcan
            @auth
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-full border border-sage-mid px-3.5 text-meta font-medium whitespace-nowrap hover:border-sage md:px-5.5">{{ __('auth.logout') }}</button>
                </form>
            @else
                <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center rounded-full border border-sage-mid px-3.5 text-meta font-medium whitespace-nowrap hover:border-sage md:px-5.5">{{ __('site.login') }}</a>
            @endauth
        </nav>
    </div>
</header>
