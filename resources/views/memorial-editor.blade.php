<x-layouts.app :title="$memorial ? __('editor.edit_title') : __('editor.create_title')" :noindex="true">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-190 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-2">
                <h1 class="font-serif text-[28px] leading-normal font-medium text-ink md:text-4xl">{{ $memorial ? __('editor.edit_title') : __('editor.create_title') }}</h1>
                @unless ($memorial)
                    <p class="max-w-[60ch] leading-[1.7]">{{ __('editor.intro') }}</p>
                @endunless
            </div>

            <livewire:memorial-editor :memorial="$memorial" />

            @if ($memorial)
                <livewire:media-manager :memorial="$memorial" />
                <livewire:message-moderation :memorial="$memorial" />
            @endif
        </div>
    </div>
</x-layouts.app>
