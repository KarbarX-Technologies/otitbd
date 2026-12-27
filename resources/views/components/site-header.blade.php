<header class="flex justify-center px-5 py-3 md:px-10 md:py-4.5">
    <div class="flex w-full max-w-280 items-center justify-between gap-2.5">
        <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center gap-2.5 text-sage">
            <x-logo class="h-[35px] w-8" />
            <span lang="en" class="max-[385px]:sr-only font-serif text-[21px] leading-[1.4] font-medium tracking-[0.01em] whitespace-nowrap md:text-2xl">OtitBD</span>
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

            @auth
                {{-- Native <details>: opens without JS; Alpine (where loaded) closes it on an outside tap or Esc. --}}
                <details class="relative" x-data @click.outside="$el.open = false" @keydown.escape="$el.open = false">
                    <summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-1.5 rounded-full border border-sage-mid px-3.5 text-meta font-medium whitespace-nowrap hover:border-sage md:px-5.5 [&::-webkit-details-marker]:hidden">
                        {{ __('site.account_menu') }}
                        <x-icon name="chevron-down" class="size-4" />
                    </summary>
                    <ul class="absolute top-full right-0 z-20 mt-2 flex min-w-52 flex-col rounded-panel border border-line bg-surface p-1.5 shadow-card">
                        <li><a href="{{ route('my.memorials') }}" class="flex min-h-11 items-center rounded-field px-3 text-ui whitespace-nowrap hover:bg-sage-tint">{{ __('editor.mine') }}</a></li>
                        @if (config('features.family_tree'))
                            <li><a href="{{ route('my.family') }}" class="flex min-h-11 items-center rounded-field px-3 text-ui whitespace-nowrap hover:bg-sage-tint">{{ __('tree.menu') }}</a></li>
                            <li><a href="{{ route('occasions.index') }}" class="flex min-h-11 items-center rounded-field px-3 text-ui whitespace-nowrap hover:bg-sage-tint">{{ __('occasions.menu') }}</a></li>
                        @endif
                        <li hidden data-install-option><button type="button" data-install class="min-h-11 w-full rounded-field px-3 text-left text-ui hover:bg-sage-tint">{{ __('site.install') }}</button></li>
                        <li><a href="{{ route('account.edit') }}" class="flex min-h-11 items-center rounded-field px-3 text-ui whitespace-nowrap hover:bg-sage-tint">{{ __('account.title') }}</a></li>
                        @can('admin')
                            <li><a href="{{ route('admin.dashboard') }}" class="flex min-h-11 items-center rounded-field px-3 text-ui whitespace-nowrap hover:bg-sage-tint">{{ __('admin.title') }}</a></li>
                        @endcan
                        <li class="mt-1 border-t border-line pt-1">
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="flex min-h-11 w-full cursor-pointer items-center rounded-field px-3 text-left text-ui whitespace-nowrap hover:bg-sage-tint">{{ __('auth.logout') }}</button>
                            </form>
                        </li>
                    </ul>
                </details>
            @else
                <a href="{{ route('login') }}" class="site-login inline-flex min-h-11 items-center rounded-full border border-sage-mid px-3.5 text-meta font-medium whitespace-nowrap hover:border-sage md:px-5.5">{{ __('site.login') }}</a>
            @endauth
        </nav>
    </div>
</header>
