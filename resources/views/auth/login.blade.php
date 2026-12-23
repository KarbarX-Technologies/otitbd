@php
    use App\Support\Phone;

    $codePhone ??= null;
    $field = 'h-13 w-full rounded-field border border-field bg-surface-raised px-4 text-lg text-ink hover:border-sage-mid aria-invalid:border-gold';
    $button = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark';
@endphp
<x-layouts.app :title="__('auth.title')" :noindex="true" mood="still">
    <section class="flex grow justify-center px-5 pt-8 pb-16 md:px-10 md:pt-16 md:pb-24">
        <div class="flex w-full max-w-110 flex-col gap-6 self-start rounded-panel border border-line bg-surface p-6 shadow-card md:p-8">
            <x-branch class="h-10 w-20" />

            @if ($codePhone === null)
                <div class="flex flex-col gap-2">
                    <h1 class="text-display">{{ __('auth.title') }}</h1>
                    <p class="leading-[1.7] text-pretty">{{ __('auth.intro') }}</p>
                </div>

                <form method="POST" action="{{ route('login.send') }}" class="flex flex-col gap-5" novalidate>
                    @csrf
                    <div class="flex flex-col gap-2">
                        <label for="phone" class="text-label font-medium text-ink">{{ __('auth.phone') }}</label>
                        <input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" required autofocus
                            value="{{ old('phone') }}" placeholder="@digits('01XXXXXXXXX')" class="{{ $field }}"
                            @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror>
                        @error('phone')
                            <p id="phone-error" class="text-meta leading-[1.6] text-gold">@digits($message)</p>
                        @enderror
                    </div>
                    <button type="submit" class="{{ $button }}">{{ __('auth.send') }}</button>
                </form>

                <div class="flex flex-col gap-1 border-t border-line pt-4">
                    <a href="{{ route('login.password') }}" class="inline-flex min-h-11 items-center self-start text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('auth.use_password') }}</a>
                    <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center self-start text-ui text-muted underline decoration-line-dashed underline-offset-5 hover:text-sage">{{ __('auth.register_link') }}</a>
                </div>
            @else
                <div class="flex flex-col gap-2">
                    <h1 class="text-display">{{ __('auth.code_title') }}</h1>
                    <p class="leading-[1.7] text-pretty">@digits(__('auth.code_sent', ['phone' => Phone::local($codePhone)]))</p>
                </div>

                <form method="POST" action="{{ route('login.verify') }}" class="flex flex-col gap-5" novalidate>
                    @csrf
                    <div class="flex flex-col gap-2">
                        <label for="code" class="text-label font-medium text-ink">{{ __('auth.code') }}</label>
                        <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus
                            class="{{ $field }} tracking-[0.3em]"
                            @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                        @error('code')
                            <p id="code-error" class="text-meta leading-[1.6] text-gold">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" class="{{ $button }}">{{ __('auth.verify') }}</button>
                </form>

                <div class="flex flex-col gap-1 border-t border-line pt-4">
                    @if ($resendIn > 0)
                        <p class="text-meta leading-[1.6] text-muted">@digits(__('auth.resend_in', ['seconds' => $resendIn]))</p>
                    @else
                        <form method="POST" action="{{ route('login.send') }}">
                            @csrf
                            <input type="hidden" name="phone" value="{{ Phone::local($codePhone) }}">
                            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('auth.resend') }}</button>
                        </form>
                    @endif
                    @error('phone')
                        <p class="text-meta leading-[1.6] text-gold">@digits($message)</p>
                    @enderror
                    <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center self-start text-ui text-muted underline decoration-line-dashed underline-offset-5 hover:text-sage">{{ __('auth.other_number') }}</a>
                </div>
            @endif
        </div>
    </section>
</x-layouts.app>
