<x-layouts.app :title="__('auth.check_title')" :noindex="true" mood="still">
    <section class="flex grow justify-center px-5 pt-8 pb-16 md:px-10 md:pt-16 md:pb-24">
        <div class="flex w-full max-w-110 flex-col gap-6 self-start rounded-panel border border-line bg-surface p-6 shadow-card md:p-8">
            <x-branch class="h-10 w-20" />

            <div class="flex flex-col gap-2">
                <h1 class="text-display">{{ __('auth.check_title') }}</h1>
                <p class="leading-[1.7] text-pretty break-words">@digits(__('auth.check_sent', ['email' => $email]))</p>
            </div>

            @if (session('status'))
                <p role="status" class="rounded-card border border-line bg-surface-raised p-4 leading-[1.7]">{{ session('status') }}</p>
            @endif

            <div class="flex flex-col gap-1 border-t border-line pt-4">
                @if ($resendIn > 0)
                    <p class="text-meta leading-[1.6] text-muted">@digits(__('auth.email_resend_in', ['seconds' => $resendIn]))</p>
                @else
                    <form method="POST" action="{{ route('register.resend') }}">
                        @csrf
                        <input type="hidden" name="email" value="{{ $email }}">
                        <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('auth.email_resend') }}</button>
                    </form>
                @endif
                @error('email')
                    <p class="text-meta leading-[1.6] text-gold">@digits($message)</p>
                @enderror
                <a href="{{ route('login.password') }}" class="inline-flex min-h-11 items-center self-start text-ui text-muted underline decoration-line-dashed underline-offset-5 hover:text-sage">{{ __('auth.have_account') }}</a>
            </div>
        </div>
    </section>
</x-layouts.app>
