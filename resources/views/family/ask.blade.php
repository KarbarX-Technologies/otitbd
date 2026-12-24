<x-layouts.app :title="__('family.ask_title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __('family.ask_title') }}</h1>
                <p class="leading-[1.7]">{{ $memorial->name }}</p>
            </div>
            @if ($waiting)
                <p class="glass sheet leading-[1.7]">{{ __('family.ask_waiting') }}</p>
            @else
                <form method="POST" action="{{ route('memorials.ask.store', $memorial) }}" novalidate class="glass sheet flex flex-col gap-5">
                    @csrf
                    <p class="leading-[1.7]">{{ __('family.ask_intro') }}</p>
                    <fieldset class="flex flex-col" @error('cause') aria-describedby="ask-cause-error" @enderror>
                        <legend class="text-label font-medium text-ink">{{ __('family.ask_cause') }}</legend>
                        @foreach (\App\Enums\TransferCause::cases() as $cause)
                            <label class="flex min-h-12 cursor-pointer items-center gap-3 text-ui text-ink">
                                <input type="radio" name="cause" value="{{ $cause->value }}" @checked(old('cause') === $cause->value) class="size-5 accent-sage">{{ __('family.causes.'.$cause->value) }}
                            </label>
                        @endforeach
                        @error('cause') <p id="ask-cause-error" class="text-meta text-gold">{{ $message }}</p> @enderror
                    </fieldset>
                    <div class="flex flex-col gap-2">
                        <label for="ask-reason" class="text-label font-medium text-ink">{{ __('family.ask_reason') }}</label>
                        <textarea id="ask-reason" name="reason" rows="4" maxlength="1000" class="w-full rounded-field border border-field bg-surface-raised px-3.5 py-3 text-ui leading-[1.7] text-ink"
                            @error('reason') aria-invalid="true" aria-describedby="ask-reason-error" @enderror>{{ old('reason') }}</textarea>
                        @error('reason') <p id="ask-reason-error" class="text-meta text-gold">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark">{{ __('family.ask_send') }}</button>
                </form>
            @endif
            <a href="{{ route('memorials.members', $memorial) }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('family.back') }}</a>
        </div>
    </div>
</x-layouts.app>
