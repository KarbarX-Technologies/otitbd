@php($last = $way[array_key_last($way)])
<x-layouts.app :title="__('find.way')" :noindex="true" mood="still">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[27px] leading-normal font-medium text-ink wrap-anywhere md:text-4xl">{{ $last['shown']->name }}</h1>
                <p class="text-lg leading-[1.7]">{{ __('find.yours', ['relation' => $last['relation']]) }}</p>
            </div>
            <ol class="glass sheet flex flex-col" aria-label="{{ __('find.way') }}">
                @foreach ($way as $i => $step)
                    <li @class(['flex flex-col py-3 text-center', 'border-t border-line' => ! $loop->first])>
                        @if ($step === null)
                            <span class="text-muted">{{ __('find.a_relative') }}</span>
                        @else
                            @if ($links[$i])
                                <a href="{{ $links[$i] }}" class="inline-flex min-h-11 items-center justify-center font-serif text-lg font-medium text-ink underline decoration-sage-mid underline-offset-5 wrap-anywhere hover:text-sage">{{ $step['shown']->name }}</a>
                            @else
                                <span class="font-serif text-lg font-medium text-ink wrap-anywhere">{{ $step['shown']->name }}</span>
                            @endif
                            <span class="text-meta text-muted">{{ $step['relation'] ?? __('kinship.you') }}</span>
                        @endif
                    </li>
                @endforeach
            </ol>
            @if (in_array(null, $way, true))
                <p class="text-center text-meta leading-[1.6] text-muted">{{ __('find.a_relative_note') }}</p>
            @endif
            <a href="{{ route('find.index') }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('find.again') }}</a>
        </div>
    </div>
</x-layouts.app>
