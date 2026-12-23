@php
    $link = 'inline-flex min-h-11 items-center gap-2 self-start text-ui font-medium underline decoration-sage-mid underline-offset-[5px]';
@endphp
<x-layouts.app :title="__('about.title')">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <article class="flex w-full max-w-190 min-w-0 flex-col gap-10">
            <div class="flex flex-col gap-3">
                <h1 class="font-serif text-[28px] leading-normal font-medium text-ink md:text-4xl">{{ __('about.title') }}</h1>
                <p class="text-md leading-[1.75] md:text-lg">{{ __('about.lead') }}</p>
            </div>

            <div class="glass sheet flex flex-col gap-10">
                <section aria-labelledby="why" class="flex flex-col gap-2">
                    <h2 id="why" class="text-2xl">{{ __('about.why_heading') }}</h2>
                    <p class="leading-[1.75]">{{ __('about.why_text') }}</p>
                    <p class="leading-[1.75]">{{ __('about.own_page_text') }}</p>
                </section>

                <section aria-labelledby="nonprofit" class="flex flex-col gap-2">
                    <h2 id="nonprofit" class="text-2xl">{{ __('about.nonprofit_heading') }}</h2>
                    <p class="leading-[1.75]">{{ __('about.nonprofit_text') }}</p>
                    <a href="{{ route('ledger') }}" class="{{ $link }}">
                        {{ __('about.ledger_link') }}
                        <x-icon name="arrow-right" class="size-4.5" />
                    </a>
                </section>

                <section aria-labelledby="family" class="flex flex-col gap-2">
                    <h2 id="family" class="text-2xl">{{ __('about.family_heading') }}</h2>
                    <p class="leading-[1.75]">{{ __('about.family_text') }}</p>
                    <a href="{{ route('privacy') }}" class="{{ $link }}">
                        {{ __('about.privacy_link') }}
                        <x-icon name="arrow-right" class="size-4.5" />
                    </a>
                </section>

                <section aria-labelledby="who" class="flex flex-col gap-2">
                    <h2 id="who" class="text-2xl">{{ __('about.who_heading') }}</h2>
                    <p class="leading-[1.75]">{{ __('about.who_text') }}</p>
                </section>

                <div class="flex flex-col items-center gap-4 border-t border-line pt-10 text-center">
                    <x-branch class="h-15 w-30" />
                    <a href="{{ route('memorials.create') }}" class="inline-flex min-h-14 items-center justify-center rounded-button bg-sage px-6 text-lg font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised">{{ __('about.create') }}</a>
                    <a href="{{ route('contact') }}" class="inline-flex min-h-11 items-center text-ui font-medium underline decoration-sage-mid underline-offset-[5px]">{{ __('about.contact_link') }}</a>
                </div>
            </div>
        </article>
    </div>
</x-layouts.app>
