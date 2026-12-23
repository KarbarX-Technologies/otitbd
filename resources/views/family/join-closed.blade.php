<x-layouts.app :title="__('family.join_closed_title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-4 text-center">
            <h1 class="font-serif text-[25px] leading-normal font-medium text-ink md:text-4xl">{{ __('family.join_closed_title') }}</h1>
            <p class="leading-[1.7]">@digits(__('family.join_closed'))</p>
        </div>
    </div>
</x-layouts.app>
