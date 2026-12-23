@php
    $field = 'h-13 w-full rounded-field border border-field bg-surface-raised px-4 text-lg text-ink hover:border-sage-mid aria-invalid:border-gold';
    $inputs = [
        ['name', 'auth.name', 'text', 'name', false],
        ['email', 'auth.email', 'email', 'email', true],
        ['password', 'account.new_password', 'password', 'new-password', true],
        ['password_confirmation', 'account.confirm_password', 'password', 'new-password', true],
    ];
@endphp
<x-layouts.app :title="__('auth.register_title')" :noindex="true" mood="still">
    <section class="flex grow justify-center px-5 pt-8 pb-16 md:px-10 md:pt-16 md:pb-24">
        <div class="flex w-full max-w-110 flex-col gap-6 self-start rounded-panel border border-line bg-surface p-6 shadow-card md:p-8">
            <x-branch class="h-10 w-20" />

            <div class="flex flex-col gap-2">
                <h1 class="text-display">{{ __('auth.register_title') }}</h1>
                <p class="leading-[1.7] text-pretty">{{ __('auth.register_intro') }}</p>
            </div>

            <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-5" novalidate>
                @csrf
                @foreach ($inputs as [$name, $label, $type, $autocomplete, $required])
                    <div class="flex flex-col gap-2">
                        <label for="{{ $name }}" class="text-label font-medium text-ink">{{ __($label) }}</label>
                        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" autocomplete="{{ $autocomplete }}" @required($required) @if ($name === 'email') autocapitalize="none" spellcheck="false" @endif
                            @if ($type !== 'password') value="{{ old($name) }}" @endif class="{{ $field }}"
                            @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
                        @if ($name === 'password')
                            <p class="text-meta leading-[1.6] text-muted">{{ __('account.new_password_hint') }}</p>
                        @endif
                        @error($name)
                            <p id="{{ $name }}-error" class="text-meta leading-[1.6] text-gold">@digits($message)</p>
                        @enderror
                    </div>
                @endforeach
                <button type="submit" class="inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark">{{ __('auth.register') }}</button>
            </form>

            <div class="border-t border-line pt-4">
                <a href="{{ route('login.password') }}" class="inline-flex min-h-11 items-center text-ui text-muted underline decoration-line-dashed underline-offset-5 hover:text-sage">{{ __('auth.have_account') }}</a>
            </div>
        </div>
    </section>
</x-layouts.app>
