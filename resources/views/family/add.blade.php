<x-layouts.app :title="__('family.add_title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-190 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1">
                <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __('family.add_title') }}</h1>
                <p class="leading-[1.7]">{{ $memorial->name }}</p>
            </div>
            @cannot('update', $memorial)
                <p class="rounded-card bg-sage-tint p-4 leading-[1.7]">{{ __('family.add_wait_note') }}</p>
            @endcannot
            <div class="glass sheet flex flex-col gap-6">
                <livewire:media-manager :memorial="$memorial" />
                <livewire:story-editor :memorial="$memorial" />
            </div>
            <a href="{{ route('memorials.show', $memorial) }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('family.back') }}</a>
        </div>
    </div>
</x-layouts.app>
