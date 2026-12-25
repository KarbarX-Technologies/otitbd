@php
    use App\Support\Phone;

    $field = 'h-13 w-full rounded-field border border-field bg-surface-raised px-4 text-lg text-ink hover:border-sage-mid aria-invalid:border-gold';
    $passwordFields = array_filter([
        $needsCurrentPassword ? ['current_password', 'account.current_password', 'current-password'] : null,
        ['password', 'account.new_password', 'new-password'],
        ['password_confirmation', 'account.confirm_password', 'new-password'],
    ]);
    $button = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark';
    $section = 'flex flex-col gap-5 rounded-panel border border-line bg-surface p-6 shadow-card md:p-8';
@endphp
<x-layouts.app :title="__('account.title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-110 min-w-0 flex-col gap-6">
            <h1 class="font-serif text-[28px] leading-normal font-medium text-ink md:text-4xl">{{ __('account.title') }}</h1>

            @if (session('status'))
                <p role="status" class="rounded-card border border-line bg-surface p-4 leading-[1.7] break-words">{{ session('status') }}</p>
            @endif

            <section class="{{ $section }}">
                <div class="flex flex-col gap-2">
                    <h2 class="font-serif text-xl font-medium text-ink">{{ __('account.email_heading') }}</h2>
                    {{-- An email is shown as typed: its digits are part of the address. --}}
                    <p class="leading-[1.7] text-pretty break-words">{{ $user->email === null ? __('account.email_none') : __('account.email_current', ['email' => $user->email]) }}</p>
                </div>

                <form method="POST" action="{{ route('account.email') }}" class="flex flex-col gap-5" novalidate>
                    @csrf
                    <div class="flex flex-col gap-2">
                        <label for="email" class="text-label font-medium text-ink">{{ __('account.email_new') }}</label>
                        <input id="email" name="email" type="email" autocomplete="email" autocapitalize="none" spellcheck="false" required
                            value="{{ old('email') }}" class="{{ $field }}"
                            @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                        @error('email')
                            <p id="email-error" class="text-meta leading-[1.6] text-gold">@digits($message)</p>
                        @enderror
                    </div>
                    <button type="submit" class="{{ $button }}">{{ __('account.email_send') }}</button>
                </form>
            </section>

            <section class="{{ $section }}">
                <div class="flex flex-col gap-2">
                    <h2 class="font-serif text-xl font-medium text-ink">{{ __('account.phone_heading') }}</h2>
                    <p class="leading-[1.7] text-pretty">@digits($user->phone === null ? __('account.phone_none') : __('account.phone_current', ['phone' => Phone::local($user->phone)]))</p>
                </div>

                @if (is_string($pendingPhone))
                    <form method="POST" action="{{ route('account.phone.verify') }}" class="flex flex-col gap-5" novalidate>
                        @csrf
                        <p class="leading-[1.7] text-pretty">@digits(__('account.phone_code_sent', ['phone' => Phone::local($pendingPhone)]))</p>
                        <div class="flex flex-col gap-2">
                            <label for="code" class="text-label font-medium text-ink">{{ __('auth.code') }}</label>
                            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus
                                class="{{ $field }} tracking-[0.3em]"
                                @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                            @error('code')
                                <p id="code-error" class="text-meta leading-[1.6] text-gold">{{ $message }}</p>
                            @enderror
                        </div>
                        <button type="submit" class="{{ $button }}">{{ __('account.phone_save') }}</button>
                    </form>
                @endif

                <form method="POST" action="{{ route('account.phone') }}" class="flex flex-col gap-5" novalidate>
                    @csrf
                    <div class="flex flex-col gap-2">
                        <label for="phone" class="text-label font-medium text-ink">{{ __('account.phone_new') }}</label>
                        <input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" required
                            value="{{ old('phone') }}" placeholder="@digits('01XXXXXXXXX')" class="{{ $field }}"
                            @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror>
                        @error('phone')
                            <p id="phone-error" class="text-meta leading-[1.6] text-gold">@digits($message)</p>
                        @enderror
                    </div>
                    <button type="submit" class="{{ $button }}">{{ __('auth.send') }}</button>
                </form>
            </section>

            <section class="{{ $section }}">
                <div class="flex flex-col gap-2">
                    <h2 class="font-serif text-xl font-medium text-ink">{{ __('account.password_heading') }}</h2>
                    <p class="leading-[1.7] text-pretty">{{ ! $hasPassword ? __('account.password_intro_new') : ($needsCurrentPassword ? __('account.password_intro_change') : __('account.password_intro_reset')) }}</p>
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
                    <button type="submit" class="{{ $button }}">{{ __('account.save_password') }}</button>
                </form>
            </section>

            @if (config('features.family_tree'))
                <section id="findable" class="{{ $section }}">
                    <div class="flex flex-col gap-2">
                        <h2 class="font-serif text-xl font-medium text-ink">{{ __('find.switch') }}</h2>
                        <p class="leading-[1.7] text-pretty">{{ __('find.switch_note') }}</p>
                        <p class="font-medium text-ink">{{ __($user->findable_at ? 'find.is_on' : 'find.is_off') }}</p>
                    </div>
                    @if ($user->findable_at === null && $whyNotFindable !== null)
                        <p class="text-meta leading-[1.6]">{{ __('find.not_yet_'.$whyNotFindable) }}</p>
                    @else
                        <form method="POST" action="{{ route('find.allow') }}">
                            @csrf
                            @method('PUT')
                            <button type="submit" name="allow" value="{{ $user->findable_at ? '0' : '1' }}" class="{{ $button }}">{{ __($user->findable_at ? 'find.turn_off' : 'find.turn_on') }}</button>
                        </form>
                    @endif
                    <div class="flex flex-col gap-2 border-t border-line pt-5">
                        <h3 class="font-medium text-ink">{{ __('find.asks_switch') }}</h3>
                        <p class="leading-[1.7] text-pretty">{{ __('find.asks_switch_note') }}</p>
                        <p class="font-medium text-ink">{{ __($user->phone_asks_off_at ? 'find.is_off' : 'find.is_on') }}</p>
                    </div>
                    <form method="POST" action="{{ route('find.asks.allow') }}">
                        @csrf
                        @method('PUT')
                        <button type="submit" name="allow" value="{{ $user->phone_asks_off_at ? '1' : '0' }}" class="{{ $button }}">{{ __($user->phone_asks_off_at ? 'find.turn_on' : 'find.turn_off') }}</button>
                    </form>
                </section>
            @endif

            <a href="{{ route('my.memorials') }}" class="inline-flex min-h-11 items-center self-start text-ui text-muted underline decoration-line-dashed underline-offset-5 hover:text-sage">{{ __('editor.mine') }}</a>
        </div>
    </div>
</x-layouts.app>
