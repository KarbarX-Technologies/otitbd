@php($pill = 'flex min-h-12 cursor-pointer items-center justify-center rounded-full border border-field bg-surface-raised px-2 text-ui text-ink has-checked:border-sage has-checked:bg-sage has-checked:text-surface-raised has-focus-visible:outline-2 has-focus-visible:outline-gold')
<x-layouts.app :title="__('tree.edit')" :noindex="true" mood="still">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <h1 class="text-center font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __('tree.edit') }}</h1>
            <form method="POST" action="{{ route('people.update', $person) }}" novalidate class="glass sheet group flex flex-col gap-5">
                @csrf
                @method('PUT')
                @if ($person->memorial_id === null)
                    @include('tree.facts', ['person' => $person, 'facts' => $facts])
                @endif
                {{-- Asked only when no relation has said it yet; a wrong answer can be put right. --}}
                <{{ $person->gender ? 'details' : 'div' }}>
                    @if ($person->gender)
                        <summary class="flex min-h-11 cursor-pointer items-center text-ui text-sage underline underline-offset-4">{{ __('tree.wrong_word') }}</summary>
                    @endif
                    <fieldset class="flex min-w-0 flex-col">
                        <legend class="mb-2 text-label font-medium text-ink">{{ __('tree.gender') }}</legend>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach ($person->familyWords() as $value => $word)
                                <label class="{{ $pill }}"><input type="radio" name="gender" value="{{ $value }}" class="sr-only" @checked(old('gender', (string) $person->gender?->value) === $value)>{{ $word->label(null) }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                </{{ $person->gender ? 'details' : 'div' }}>
                <button type="submit" class="inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark">{{ __('tree.save') }}</button>
                <a href="{{ route('people.show', $person) }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('family.back') }}</a>
            </form>
        </div>
    </div>
</x-layouts.app>
