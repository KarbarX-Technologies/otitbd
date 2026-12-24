@php
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Str;

    /* Change this date whenever the policy text changes. */
    $updated = Carbon::parse('2026-12-24');
@endphp
<x-layouts.app :title="__('privacy.title')">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <article class="flex w-full max-w-190 min-w-0 flex-col gap-10">
            <div class="flex flex-col gap-3">
                <h1 class="font-serif text-[28px] leading-normal font-medium text-ink md:text-4xl">{{ __('privacy.title') }}</h1>
                <p class="text-meta text-muted">
                    <time datetime="{{ $updated->toDateString() }}">@digits(__('privacy.updated', ['date' => $updated->locale(app()->getLocale())->translatedFormat('j F Y')]))</time>
                </p>
                <p class="text-md leading-[1.75] md:text-lg">{{ __('privacy.summary') }}</p>
            </div>

            <div class="glass sheet flex flex-col gap-10">
                @foreach (__('privacy.sections') as $number => $section)
                    <section aria-labelledby="privacy-{{ $number + 1 }}" class="flex flex-col gap-3">
                        <h2 id="privacy-{{ $number + 1 }}" class="text-2xl">@digits($number + 1). {{ $section['heading'] }}</h2>
                        <ul class="flex list-disc flex-col gap-2 ps-5 marker:text-sage-mid">
                            @foreach ($section['items'] as $item)
                                <li class="leading-[1.75] [&_strong]:font-medium [&_strong]:text-ink">{!! Str::inlineMarkdown($item) !!}</li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach

                <a href="{{ route('contact') }}" class="inline-flex min-h-11 items-center gap-2 self-start text-ui font-medium underline decoration-sage-mid underline-offset-[5px]">
                    {{ __('privacy.contact_link') }}
                    <x-icon name="arrow-right" class="size-4.5" />
                </a>
            </div>
        </article>
    </div>
</x-layouts.app>
