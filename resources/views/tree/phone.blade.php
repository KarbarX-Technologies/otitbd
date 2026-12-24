{{-- One number for one person. Who will see it stands above the button. --}}
@php
    use App\Support\Phone;

    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    // A child, or someone whose own page does not say when they were born: no number can be kept.
    $isOpen = $asksYear || $person->mayHavePhone();
    $back = $person->home->isTreeFamily(auth()->user()) ? route('memorials.family.tree', [$person->home, 'person' => $person->slug]) : route('people.show', $person);
@endphp
<x-layouts.app :title="__('tree.phone_title')" :noindex="true" mood="still">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <div class="text-center">
                <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __('tree.phone_title') }}</h1>
                <p class="text-lg wrap-anywhere">{{ $person->name }}</p>
            </div>
            <div class="glass sheet flex flex-col gap-5">
                @if ($isOpen)
                    <form method="POST" action="{{ route('people.phone.save', $person) }}" novalidate class="flex flex-col gap-5">
                        @csrf
                        @method('PUT')
                        @if ($asksYear)
                            <div class="flex flex-col gap-1">
                                <label for="birth-year" class="{{ $label }} mb-1">{{ __('tree.phone_birth_year') }}</label>
                                <input id="birth-year" name="birth_year" type="text" inputmode="numeric" maxlength="4" autocomplete="off" placeholder="{{ __('tree.birth_example') }}" value="@digits((string) old('birth_year'))" class="{{ $field }}"
                                    aria-describedby="birth-year-note @error('birth_year') birth-year-error @enderror" @error('birth_year') aria-invalid="true" @enderror>
                                @error('birth_year') <p id="birth-year-error" class="{{ $error }}">{{ $message }}</p> @enderror
                                <label class="flex min-h-11 cursor-pointer items-center gap-3 text-meta"><input type="checkbox" name="birth_about" value="1" class="size-5 accent-sage" @checked(old('birth_about'))>{{ __('tree.about') }}</label>
                                <p id="birth-year-note" class="text-meta leading-[1.6] text-muted">{{ __('tree.phone_adults') }}</p>
                            </div>
                        @endif
                        <div class="flex flex-col gap-2">
                            <label for="phone" class="{{ $label }}">{{ __('tree.phone') }}</label>
                            <input id="phone" name="phone" type="tel" inputmode="tel" maxlength="20" autocomplete="off" value="@digits((string) old('phone', $phone === null ? '' : Phone::local($phone)))" class="{{ $field }}"
                                aria-describedby="phone-note @error('phone') phone-error @enderror" @error('phone') aria-invalid="true" @enderror>
                            @error('phone') <p id="phone-error" class="{{ $error }}">{{ $message }}</p> @enderror
                        </div>
                        <p id="phone-note" class="rounded-card bg-sage-tint p-4 text-meta leading-[1.7]">{{ __('tree.phone_note') }}</p>
                        <button type="submit" class="inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark">{{ __('tree.save') }}</button>
                    </form>
                @else
                    <p class="leading-[1.7]">{{ __('tree.phone_adults') }}</p>
                @endif
                @if ($hasPhone)
                    <form method="POST" action="{{ route('people.phone.remove', $person) }}" class="flex justify-center">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center text-ui text-sage underline underline-offset-4">{{ __('tree.phone_remove') }}</button>
                    </form>
                @endif
                <a href="{{ $back }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('family.back') }}</a>
            </div>
        </div>
    </div>
</x-layouts.app>
