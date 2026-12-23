<x-layouts.app :title="__('heirs.report.title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-190 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-2">
                <h1 class="font-serif text-[28px] leading-normal font-medium text-ink md:text-4xl">{{ __('heirs.report.title') }}</h1>
                <p class="max-w-[60ch] leading-[1.7]">{{ __('heirs.report.intro') }}</p>
            </div>

            <livewire:heir-pages />
            <livewire:claim-form />
        </div>
    </div>
</x-layouts.app>
