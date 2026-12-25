@php
    $isStart = $pages->isEmpty();
    $rows = $isStart ? [
        [route('memorials.create', ['for' => 'tree']), __('tree.start_other'), __('tree.start_other_text')],
        [route('memorials.create-own', ['for' => 'tree']), __('tree.start_self'), __('tree.start_self_text')],
    ] : $pages->map(fn ($page) => [route('memorials.family', $page), $page->name, null])->all();
@endphp
<x-layouts.app :title="__('tree.menu')" :noindex="true" mood="still">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __($isStart ? 'tree.start_question' : 'tree.menu') }}</h1>
                <p class="leading-[1.7]">{{ __($isStart ? 'tree.start_text' : 'tree.choose') }}</p>
            </div>
            @includeUnless($isStart, 'find.form')
            <ul class="glass sheet flex flex-col divide-y divide-line">
                @foreach ($rows as [$address, $label, $text])
                    <li>
                        <a href="{{ $address }}" class="group flex min-h-16 items-center justify-between gap-4 py-3">
                            <span class="flex min-w-0 flex-col">
                                <span class="font-serif text-lg font-medium text-ink group-hover:text-sage">{{ $label }}</span>
                                @if ($text)
                                    <span class="text-meta leading-[1.6] text-muted">{{ $text }}</span>
                                @else
                                    <x-life-years :memorial="$pages[$loop->index]" class="text-meta text-muted" />
                                @endif
                            </span>
                            <x-icon name="chevron-right" class="size-5 shrink-0 text-sage" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</x-layouts.app>
