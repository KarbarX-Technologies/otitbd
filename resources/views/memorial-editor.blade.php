@php($title = $memorial ? __('editor.edit_title') : ($own ? __('editor.own_title') : __('editor.create_title')))
<x-layouts.app :title="$title" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-190 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-2">
                <h1 class="font-serif text-[28px] leading-normal font-medium text-ink md:text-4xl">{{ $title }}</h1>
                @unless ($memorial)
                    <p class="max-w-[60ch] leading-[1.7]">{{ $own ? __('editor.own_intro') : __('editor.intro') }}</p>
                @endunless
            </div>

            <div class="glass sheet flex flex-col gap-6">
                <livewire:memorial-editor :memorial="$memorial" :own="$own" :person="$person ?? null" :for-tree="$forTree ?? false" />

                @if ($memorial)
                    <livewire:media-manager :memorial="$memorial" />
                    @if ($own)
                        <livewire:heir-manager :memorial="$memorial" />
                    @endif
                    <livewire:message-moderation :memorial="$memorial" />
                    @if (config('features.family_tree') && auth()->user()?->can('growTree', $memorial))
                        <a href="{{ route('memorials.family.tree', $memorial) }}" class="inline-flex min-h-11 items-center self-start text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('tree.menu') }}</a>
                    @endif
                    @can('transfer', $memorial)
                        <a href="{{ route('memorials.hand-over', $memorial) }}" class="inline-flex min-h-11 items-center self-start text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('family.hand_title') }}</a>
                    @endcan
                @endif
            </div>
        </div>
    </div>
</x-layouts.app>
