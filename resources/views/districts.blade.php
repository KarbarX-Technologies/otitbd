<x-layouts.app :title="__('districts.title')">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-280 min-w-0 flex-col gap-10">
            <div class="flex flex-col gap-2">
                <h1 class="font-serif text-[28px] leading-normal font-medium text-ink md:text-4xl">{{ __('districts.title') }}</h1>
                <p class="max-w-[60ch] leading-[1.7]">{{ __('districts.intro') }}</p>
            </div>

            @foreach ($divisions as $division => $districts)
                <section aria-labelledby="division-{{ Str::slug($division) }}" class="flex flex-col gap-4">
                    <h2 id="division-{{ Str::slug($division) }}" class="text-2xl">{{ __('districts.division.'.$division) }}</h2>
                    <ul class="grid grid-cols-2 gap-2.5 md:grid-cols-[repeat(auto-fill,minmax(min(200px,100%),1fr))]">
                        @foreach ($districts as $district)
                            @php($count = $counts[$district->id] ?? 0)
                            <li>
                                <a href="{{ route('search', ['district' => $district->id]) }}" class="flex min-h-14 items-center justify-between gap-2 rounded-field border border-line bg-surface py-2 pr-3.5 pl-4 text-ui text-body hover:border-sage-mid">
                                    <span class="flex min-w-0 flex-col">
                                        <span class="text-ink">{{ $district->name }}</span>
                                        @if ($count > 0)
                                            <span class="text-meta text-muted">@digits(trans_choice('districts.count', $count, ['count' => $count]))</span>
                                        @endif
                                    </span>
                                    <x-icon name="chevron-right" class="size-4 shrink-0 text-muted" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    </div>
</x-layouts.app>
