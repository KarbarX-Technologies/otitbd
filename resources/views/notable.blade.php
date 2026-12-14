<x-layouts.app :title="__('notable.title')">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-280 min-w-0 flex-col gap-10">
            <div class="flex flex-col gap-2">
                <h1 class="font-serif text-[28px] leading-normal font-medium text-ink md:text-4xl">{{ __('notable.title') }}</h1>
                <p class="max-w-[60ch] leading-[1.7]">{{ __('notable.intro') }}</p>
            </div>

            @forelse ($groups as $field => $people)
                <section aria-labelledby="field-{{ $field }}" class="flex flex-col gap-2 md:gap-5">
                    <h2 id="field-{{ $field }}" class="text-2xl">{{ __('notable.fields.'.$field) }}</h2>
                    <ul class="flex flex-col md:grid md:grid-cols-[repeat(auto-fit,minmax(min(320px,100%),1fr))] md:gap-6">
                        @foreach ($people as $person)
                            <li>
                                <x-person-card :person="$person" :tone="$loop->index" />
                            </li>
                        @endforeach
                    </ul>
                </section>
            @empty
                <p class="leading-[1.7] text-muted">{{ __('notable.empty') }}</p>
            @endforelse
        </div>
    </div>
</x-layouts.app>
