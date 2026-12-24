<x-layouts.app :title="__('family.wait_title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[25px] leading-normal font-medium text-ink md:text-4xl">{{ __('family.wait_title') }}</h1>
                <p class="leading-[1.7]">{{ $inviter ? __($memorial->isOwnPageWhileAlive() ? 'family.tree_wait_invited' : 'family.wait_invited', ['name' => $inviter]) : __('family.wait_asked') }}</p>
            </div>
            @if ($inviter)
                <div class="glass sheet flex flex-col gap-4">
                    <p class="leading-[1.7]">{{ __('family.wait_no_sms') }}</p>
                    <a href="https://wa.me/?text={{ rawurlencode(__($memorial->isOwnPageWhileAlive() ? 'family.tree_wait_message' : 'family.wait_message', ['name' => $memorial->name])) }}" target="_blank" rel="noopener noreferrer"
                        class="inline-flex min-h-13 w-full items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised">{{ __('family.wait_tell') }}</a>
                </div>
            @endif
            <a href="{{ route('my.memorials') }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('editor.mine') }}</a>
        </div>
    </div>
</x-layouts.app>
