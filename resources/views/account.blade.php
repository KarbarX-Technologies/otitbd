@php
    $field = 'h-13 w-full rounded-field border border-field bg-surface-raised px-4 text-lg text-ink hover:border-sage-mid aria-invalid:border-gold';
    $passwordFields = array_filter([
        $hasPassword ? ['current_password', 'account.current_password', 'current-password'] : null,
        ['password', 'account.new_password', 'new-password'],
        ['password_confirmation', 'account.confirm_password', 'new-password'],
    ]);
@endphp
<x-layouts.app :title="__('account.title')" :noindex="true">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-110 min-w-0 flex-col gap-6">
            <h1 class="font-serif text-[28px] leading-normal font-medium text-ink md:text-4xl">{{ __('account.title') }}</h1>

            @if (session('status'))
                <p role="status" class="rounded-card border border-line bg-surface p-4 leading-[1.7]">{{ session('status') }}</p>
            @endif

            <section class="flex flex-col gap-5 rounded-panel border border-line bg-surface p-6 shadow-card md:p-8">
                <div class="flex flex-col gap-2">
                    <h2 class="font-serif text-xl font-medium text-ink">{{ __('account.password_heading') }}</h2>
                    <p class="leading-[1.7] text-pretty">{{ $hasPassword ? __('account.password_intro_change') : __('account.password_intro_new') }}</p>
                </div>

                <form method="POST" action="{{ route('account.password') }}" class="flex flex-col gap-5" novalidate>
                    @csrf
                    @method('PUT')
                    @foreach ($passwordFields as [$name, $label, $autocomplete])
                        <div class="flex flex-col gap-2">
                            <label for="{{ $name }}" class="text-label font-medium text-ink">{{ __($label) }}</label>
                            <input id="{{ $name }}" name="{{ $name }}" type="password" autocomplete="{{ $autocomplete }}" required class="{{ $field }}"
                                @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
                            @if ($name === 'password')
                                <p class="text-meta leading-[1.6] text-muted">{{ __('account.new_password_hint') }}</p>
                            @endif
                            @error($name)
                                <p id="{{ $name }}-error" class="text-meta leading-[1.6] text-gold">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                    <button type="submit" class="inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark">{{ __('account.save_password') }}</button>
                </form>
            </section>

            <a href="{{ route('my.memorials') }}" class="inline-flex min-h-11 items-center self-start text-ui text-muted underline decoration-line-dashed underline-offset-5 hover:text-sage">{{ __('editor.mine') }}</a>
        </div>
    </div>
</x-layouts.app>
