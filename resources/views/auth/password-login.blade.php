@php
    $field = 'h-13 w-full rounded-field border border-field bg-surface-raised px-4 text-lg text-ink hover:border-sage-mid aria-invalid:border-gold';
    $button = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark';
@endphp
<x-layouts.app :title="__('auth.password_title')" :noindex="true" mood="still">
    <section class="flex grow justify-center px-5 pt-8 pb-16 md:px-10 md:pt-16 md:pb-24">
        <div class="flex w-full max-w-110 flex-col gap-6 self-start rounded-panel border border-line bg-surface p-6 shadow-card md:p-8">
            <x-branch class="h-10 w-20" />

            <div class="flex flex-col gap-2">
                <h1 class="text-display">{{ __('auth.password_title') }}</h1>
                <p class="leading-[1.7] text-pretty">{{ __('auth.password_intro') }}</p>
            </div>

            @if (session('status'))
                <p role="status" class="rounded-card border border-line bg-surface-raised p-4 leading-[1.7]">{{ session('status') }}</p>
            @endif

            <form method="POST" action="{{ route('login.password.attempt') }}" class="flex flex-col gap-5" novalidate>
                @csrf
                <div class="flex flex-col gap-2">
                    <label for="login" class="text-label font-medium text-ink">{{ __('auth.login') }}</label>
                    <input id="login" name="login" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus
                        value="{{ old('login') }}" class="{{ $field }}"
                        @error('login') aria-invalid="true" aria-describedby="login-error" @enderror>
                    @error('login')
                        <p id="login-error" class="text-meta leading-[1.6] text-gold">@digits($message)</p>
                        @if ($message === __('auth.email_unconfirmed'))
                            <a href="{{ route('register.check') }}" class="inline-flex min-h-11 items-center self-start text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('auth.email_resend') }}</a>
                        @endif
                    @enderror
                </div>
                <div class="flex flex-col gap-2">
                    <label for="password" class="text-label font-medium text-ink">{{ __('auth.password') }}</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required class="{{ $field }}"
                        @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                    @error('password')
                        <p id="password-error" class="text-meta leading-[1.6] text-gold">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="{{ $button }}">{{ __('auth.verify') }}</button>
            </form>

            <a href="{{ route('password.request') }}" class="-mt-2 inline-flex min-h-11 items-center self-start text-ui text-muted underline decoration-line-dashed underline-offset-5 hover:text-sage">{{ __('auth.forgot_link') }}</a>

            <div class="flex flex-col gap-1 border-t border-line pt-4">
                <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center self-start text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('auth.use_code') }}</a>
                <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center self-start text-ui text-muted underline decoration-line-dashed underline-offset-5 hover:text-sage">{{ __('auth.register_link') }}</a>
            </div>
        </div>
    </section>
</x-layouts.app>
