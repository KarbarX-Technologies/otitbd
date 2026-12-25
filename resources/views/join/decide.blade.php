@php
    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark';
    $outline = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid px-6 text-center text-ui font-medium text-sage hover:bg-sage-tint';
@endphp
<x-layouts.app :title="__('join.title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[25px] leading-normal font-medium text-ink md:text-4xl">{{ __('join.same_person') }}</h1>
                <p class="leading-[1.7]">{{ __('join.they_chose', ['name' => $other]) }}</p>
            </div>
            @foreach ($pairs as $pair)
                <div class="glass sheet flex flex-col gap-4">
                    <x-join.entry :person="$pair->person" :caption="__('join.in_yours')" plain />
                    <x-join.entry :person="$pair->duplicate" :caption="__('join.in_theirs')" plain class="border-t border-line pt-4" />
                </div>
            @endforeach
            <form method="POST" action="{{ route('joinings.decide', $joining) }}" class="glass sheet flex flex-col gap-4">
                @csrf
                <ul class="flex list-disc flex-col gap-2 pl-5 text-meta leading-[1.7]">
                    @foreach (__('join.facts') as $fact)
                        <li>{{ $fact }}</li>
                    @endforeach
                </ul>
                @error('join') <p role="alert" class="text-meta leading-[1.6] text-gold">{{ $message }}</p> @enderror
                <button type="submit" name="answer" value="yes" class="{{ $main }}">{{ __('join.yes_join') }}</button>
                <button type="submit" name="answer" value="no" class="{{ $outline }}">{{ __('join.no') }}</button>
            </form>
        </div>
    </div>
</x-layouts.app>
