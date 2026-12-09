<x-layouts.app :title="__('site.coming_soon_title')">
    <section class="flex grow flex-col items-center justify-center gap-3.5 px-5 py-16 text-center md:px-10 md:py-24">
        <x-branch class="h-15 w-30" />
        <h1 class="text-display md:text-[36px]">{{ __('site.coming_soon_title') }}</h1>
        <p class="max-w-130 leading-[1.7]">{{ __('site.coming_soon_text') }}</p>
        <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center gap-2 text-ui font-medium underline decoration-sage-mid underline-offset-[5px]">{{ __('site.back_home') }}</a>
    </section>
</x-layouts.app>
