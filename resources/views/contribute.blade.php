<x-layouts.app :title="__('contribute.title')">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-190 min-w-0 flex-col gap-8">
            <div class="flex flex-col gap-2">
                <h1 class="font-serif text-[28px] leading-normal font-medium text-ink md:text-4xl">{{ __('contribute.title') }}</h1>
                <p class="max-w-[60ch] leading-[1.7]">{{ __('contribute.intro') }}
                    <a href="{{ route('ledger') }}" class="font-medium text-sage underline underline-offset-4">{{ __('contribute.ledger_link') }}</a></p>
            </div>

            @if (session('status'))
                <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ session('status') }}</p>
            @endif

            <div class="glass sheet">
                <livewire:contribute-form :page="request()->query('m')" :page-key="request()->query('key')" />
            </div>
        </div>
    </div>
</x-layouts.app>
