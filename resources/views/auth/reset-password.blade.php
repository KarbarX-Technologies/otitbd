@php
    $field = 'h-13 w-full rounded-field border border-field bg-surface-raised px-4 text-lg text-ink hover:border-sage-mid aria-invalid:border-gold';
    $button = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark';
@endphp
<x-layouts.app :title="__('auth.reset_title')" :noindex="true" mood="still">
    <section class="flex grow justify-center px-5 pt-8 pb-16 md:px-10 md:pt-16 md:pb-24">
        <div class="flex w-full max-w-110 flex-col gap-6 self-start rounded-panel border border-line bg-surface p-6 shadow-card md:p-8">
            <x-branch class="h-10 w-20" />

            <div class="flex flex-col gap-2">
                <h1 class="text-display">{{ __('auth.reset_title') }}</h1>
                <p class="leading-[1.7] text-pretty break-words">{{ __('auth.reset_intro', ['email' => $email]) }}</p>
            </div>

            <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-5" novalidate>
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <input type="hidden" name="email" value="{{ $email }}">
                {{-- Lets a password manager save the new password under the right account. --}}
                <input type="text" name="username" value="{{ $email }}" autocomplete="username" class="hidden" tabindex="-1" aria-hidden="true">
                @foreach ([['password', 'account.new_password'], ['password_confirmation', 'account.confirm_password']] as [$name, $label])
                    <div class="flex flex-col gap-2">
                        <label for="{{ $name }}" class="text-label font-medium text-ink">{{ __($label) }}</label>
                        <input id="{{ $name }}" name="{{ $name }}" type="password" autocomplete="new-password" required @if ($loop->first) autofocus @endif class="{{ $field }}"
                            @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
                        @if ($name === 'password')
                            <p class="text-meta leading-[1.6] text-muted">{{ __('account.new_password_hint') }}</p>
                        @endif
                        @error($name)
                            <p id="{{ $name }}-error" class="text-meta leading-[1.6] text-gold">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
                <button type="submit" class="{{ $button }}">{{ __('account.save_password') }}</button>
            </form>
        </div>
    </section>
</x-layouts.app>
