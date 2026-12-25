@php
    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
@endphp
{{-- The title is what WhatsApp shows as a preview, so it names nobody. --}}
<x-layouts.app :title="__('family.join_title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[25px] leading-normal font-medium text-ink md:text-4xl">{{ $inviter ? __('family.join_invited', ['name' => $inviter]) : __('family.join_title') }}</h1>
                {{-- Nothing about someone living but the name, until the family says yes. --}}
                @if ($memorial->isOwnPageWhileAlive())
                    <p class="leading-[1.7]">{{ __('family.tree_join_page', ['name' => $memorial->name]) }}</p>
                @else
                    <p class="leading-[1.7]">{{ __('family.join_page', ['name' => $memorial->name]) }} <x-life-years :memorial="$memorial" class="before:content-['·_']" /></p>
                @endif
            </div>

            <div class="glass sheet flex flex-col gap-5">
                @guest
                    <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-5" novalidate>
                        @csrf
                        <input type="hidden" name="one_password" value="1">
                        <div class="flex flex-col gap-2">
                            <label for="login" class="{{ $label }}">{{ __('auth.login') }}</label>
                            <input id="login" name="login" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required value="{{ old('login') }}" class="{{ $field }}"
                                @error('login') aria-invalid="true" aria-describedby="login-error" @enderror>
                            @error('login') <p id="login-error" class="{{ $error }}">@digits($message)</p> @enderror
                        </div>
                        <div class="flex flex-col gap-2">
                            {{-- Plain script: this page loads no Livewire, so no Alpine either. --}}
                            <div class="flex items-center justify-between gap-3">
                                <label for="password" class="{{ $label }}">{{ __('family.join_password') }}</label>
                                <button type="button" aria-pressed="false" aria-controls="password"
                                    onclick="const box = document.getElementById('password'), show = box.type === 'password'; box.type = show ? 'text' : 'password'; this.setAttribute('aria-pressed', show)" class="inline-flex min-h-11 cursor-pointer items-center text-ui text-sage underline underline-offset-4">{{ __('family.join_password_show') }}</button>
                            </div>
                            <input id="password" name="password" type="password" autocomplete="new-password" autocapitalize="none" spellcheck="false" required class="{{ $field }}"
                                aria-describedby="password-hint @error('password') password-error @enderror" @error('password') aria-invalid="true" @enderror>
                            <p id="password-hint" class="text-meta leading-[1.6] text-muted">{{ __('account.new_password_hint') }}</p>
                            @error('password') <p id="password-error" class="{{ $error }}">@digits($message)</p> @enderror
                        </div>
                        <button type="submit" class="{{ $main }}">{{ __('family.join_next') }}</button>
                    </form>
                    <p class="text-meta leading-[1.7]">{{ __('family.join_privacy') }}</p>
                    <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center self-center text-center text-ui text-sage underline underline-offset-4">{{ __('auth.have_account') }}</a>
                @else
                    <form method="POST" action="{{ $action }}" class="flex flex-col gap-5" novalidate>
                        @csrf
                        @if ($key)<input type="hidden" name="key" value="{{ $key }}">@endif
                        @if ($as)
                            <input type="hidden" name="me" value="1">
                            <div class="flex flex-col gap-1 text-center">
                                <p class="font-serif text-2xl leading-normal font-medium wrap-anywhere text-ink">{{ __('family.join_is_it_you', ['name' => $as->name]) }}</p>
                                @if ($relation) <p class="leading-[1.7]">{{ __('family.join_kin', ['of' => \App\Support\Kinship::possessive($memorial->name), 'relation' => $relation]) }}</p> @endif
                                @error('name') <p role="alert" class="{{ $error }}">@digits($message)</p> @enderror
                            </div>
                        @elseif (filled(auth()->user()?->name) && ! $errors->has('name'))
                            <p class="leading-[1.7] wrap-anywhere">{{ __('family.join_name') }}: <span class="font-medium text-ink">{{ auth()->user()->name }}</span></p>
                        @else
                        <div class="flex flex-col gap-2">
                            <label for="join-name" class="{{ $label }}">{{ __('family.join_name') }}</label>
                            <input id="join-name" name="name" type="text" maxlength="80" autocomplete="name" value="{{ old('name', auth()->user()?->name) }}" class="{{ $field }}"
                                @error('name') aria-invalid="true" aria-describedby="join-name-error" @enderror>
                            @error('name') <p id="join-name-error" class="{{ $error }}">@digits($message)</p> @enderror
                        </div>
                        @endif
                        @if (! $as || ! $relation)
                        <fieldset class="flex min-w-0 flex-col gap-2">
                            <legend class="{{ $label }} mb-2">{{ __('family.join_relation', ['name' => $memorial->name]) }}</legend>
                            <div class="grid grid-cols-3 gap-2">
                                @foreach (__('family.relations') as $relation)
                                    <label class="flex min-h-12 cursor-pointer items-center justify-center rounded-full border border-field bg-surface-raised px-2 text-ui text-ink has-checked:border-sage has-checked:bg-sage has-checked:text-surface-raised has-focus-visible:outline-2 has-focus-visible:outline-gold">
                                        <input type="radio" name="relation" value="{{ $relation }}" class="sr-only" @checked(old('relation') === $relation)>{{ $relation }}
                                    </label>
                                @endforeach
                            </div>
                            <label for="join-other" class="text-meta text-muted">{{ __('family.relation_other') }}</label>
                            <input id="join-other" name="relation_other" type="text" maxlength="40" value="{{ old('relation_other') }}" class="{{ $field }}">
                            @error('relation') <p role="alert" class="{{ $error }}">{{ $message }}</p> @enderror
                        </fieldset>
                        @endif
                        <p class="rounded-card bg-sage-tint p-4 text-meta leading-[1.7]">{{ __('family.join_privacy') }}</p>
                        <button type="submit" class="{{ $main }}">{{ __($as ? 'family.join_yes_me' : 'family.join_send') }}</button>
                    </form>
                    @if ($as)
                        <a href="{{ $notMe }}" class="inline-flex min-h-11 items-center self-center text-ui text-muted underline underline-offset-4 hover:text-ink">{{ __('family.join_not_me') }}</a>
                    @endif
                @endguest
            </div>
        </div>
    </div>
</x-layouts.app>
