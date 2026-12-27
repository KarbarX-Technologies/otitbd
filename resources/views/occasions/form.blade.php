{{-- A new list, or the name, date and note of one that is there. --}}
@php
    $field = 'w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $title = __($occasion ? 'occasions.edit' : 'occasions.create');
@endphp
<x-layouts.app :title="$title" :noindex="true" mood="still">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <h1 class="text-center font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ $title }}</h1>
            <form method="POST" action="{{ $occasion ? route('occasions.update', $occasion) : route('occasions.store') }}" novalidate class="glass sheet flex flex-col gap-5">
                @csrf
                @if ($occasion)
                    @method('PUT')
                @endif
                <div class="flex flex-col gap-2">
                    <label for="name" class="{{ $label }}">{{ __('occasions.name') }}</label>
                    <input id="name" name="name" type="text" maxlength="120" autocomplete="off" required placeholder="{{ __('occasions.name_example') }}" value="{{ old('name', $occasion?->name) }}" class="{{ $field }} h-12"
                        @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    @error('name') <p id="name-error" class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-col gap-2">
                    <label for="held-on" class="{{ $label }}">{{ __('occasions.held_on') }}</label>
                    <input id="held-on" name="held_on" type="date" value="{{ old('held_on', $occasion?->held_on?->toDateString()) }}" class="{{ $field }} h-12"
                        @error('held_on') aria-invalid="true" aria-describedby="held-on-error" @enderror>
                    @error('held_on') <p id="held-on-error" class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-col gap-2">
                    <label for="note" class="{{ $label }}">{{ __('occasions.note') }}</label>
                    <textarea id="note" name="note" rows="3" maxlength="500" class="{{ $field }} py-3 leading-[1.7]"
                        aria-describedby="note-private @error('note') note-error @enderror" @error('note') aria-invalid="true" @enderror>{{ old('note', $occasion?->note) }}</textarea>
                    @error('note') <p id="note-error" class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
                @if ($pages->count() > 1)
                    <div class="flex flex-col gap-2">
                        <label for="page" class="{{ $label }}">{{ __('occasions.page') }}</label>
                        <select id="page" name="page" class="{{ $field }} h-12">
                            @foreach ($pages as $one)
                                <option value="{{ $one->slug }}" @selected(old('page', $page->slug) === $one->slug)>{{ $one->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif (! $occasion)
                    <input type="hidden" name="page" value="{{ $page->slug }}">
                @endif
                <p id="note-private" class="rounded-card bg-sage-tint p-4 text-meta leading-[1.7]">{{ __('occasions.private') }}</p>
                <button type="submit" class="inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark">{{ __($occasion ? 'occasions.save' : 'occasions.start') }}</button>
                <a href="{{ $occasion ? route('occasions.show', $occasion) : route('occasions.index') }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('family.back') }}</a>
            </form>
        </div>
    </div>
</x-layouts.app>
