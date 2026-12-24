@php
    $quiet = 'inline-flex min-h-11 cursor-pointer items-center text-ui text-sage underline underline-offset-4';
    $pick = fn (array $query = []): string => route('memorials.family.both', [$occasion->memorial, ...$query, 'list' => $occasion->slug]);
@endphp
<x-layouts.app :title="$occasion->name" :noindex="true" mood="still">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-150 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[27px] leading-normal font-medium wrap-anywhere text-ink md:text-4xl">{{ $occasion->name }}</h1>
                @if ($occasion->held_on)
                    <p>@digits($occasion->day())</p>
                @endif
            </div>
            @if (session('status'))
                <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ session('status') }}</p>
            @endif
            <section aria-labelledby="guests-heading" class="glass sheet flex flex-col gap-3">
                @if ($occasion->note)
                    <p class="leading-[1.7] wrap-anywhere whitespace-pre-line">{{ $occasion->note }}</p>
                @endif
                <h2 id="guests-heading" class="font-serif text-xl font-medium text-ink">{{ $count === 0 ? __('occasions.no_guests') : $words->count('occasions.guests', $count) }}</h2>
                @if ($count > 0 && ! $tree->you)
                    <p class="text-meta leading-[1.7]"><a href="{{ route('memorials.family', $occasion->memorial) }}" class="text-sage underline underline-offset-4">{{ __('occasions.mark_me') }}</a></p>
                @endif
                @foreach ($groups as $side => $guests)
                    @if ($side !== '')
                        <h3 class="-mb-2 text-ui font-semibold text-gold">{{ __('occasions.sides.'.$side) }}</h3>
                    @endif
                    <ul class="flex flex-col divide-y divide-line">
                        @foreach ($guests as $person)
                            @php($guest = $rows[$person->id])
                            @php($isWrong = old('guest') === $person->slug && $errors->has('guest_note'))
                            <li id="guest-{{ $person->slug }}" class="scroll-mt-4 py-1">
                                <a href="{{ $pick(['person' => $person->slug]) }}" class="group flex min-h-14 min-w-0 flex-col justify-center py-2">
                                    <span class="font-medium wrap-anywhere text-ink group-hover:text-sage">{{ $words->name($person) }}</span>
                                    <span class="text-meta leading-[1.6] text-muted">{{ implode(' · ', array_filter([$words->label($person), $words->isLiving($person) ? '' : __('tree.passed'), $guest->came ? __('occasions.came') : ''])) }}</span>
                                </a>
                                @if ($guest->note)
                                    <p class="text-ui leading-[1.7] wrap-anywhere whitespace-pre-line">{{ $guest->note }}</p>
                                @endif
                                @if (session('saved_guest') === $person->slug)
                                    <p role="status" class="text-meta leading-[1.6] text-ink">{{ __('occasions.saved') }}</p>
                                @endif
                                <details @if ($isWrong) open @endif>
                                    <summary class="min-h-11 cursor-pointer py-2.5 text-ui text-sage" aria-label="{{ __('occasions.about_guest', ['name' => $words->name($person)]) }}">{{ __('occasions.note_and_came') }}</summary>
                                    <form method="POST" action="{{ route('occasions.guests.update', [$occasion, $person]) }}" class="flex flex-col gap-2 pb-2">
                                        @csrf
                                        @method('PUT')
                                        <label for="note-{{ $person->slug }}" class="text-label font-medium text-ink">{{ __('occasions.guest_note') }}</label>
                                        <textarea id="note-{{ $person->slug }}" name="guest_note" rows="2" maxlength="500" class="w-full rounded-field border border-field bg-surface-raised px-3.5 py-3 text-ui leading-[1.7] text-ink aria-invalid:border-gold"
                                            @if ($isWrong) aria-invalid="true" aria-describedby="note-{{ $person->slug }}-error" @endif>{{ $isWrong ? old('guest_note') : $guest->note }}</textarea>
                                        @if ($isWrong)
                                            <p id="note-{{ $person->slug }}-error" class="text-meta leading-[1.6] text-gold">{{ $errors->first('guest_note') }}</p>
                                        @endif
                                        <label class="flex min-h-11 cursor-pointer items-center gap-3 text-ui text-ink"><input type="checkbox" name="came" value="1" class="size-5 shrink-0 accent-sage" @checked($isWrong ? old('came') : $guest->came)>{{ __('occasions.came') }}</label>
                                        <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-button border border-sage-mid bg-surface-raised px-6 text-ui font-medium text-sage hover:bg-sage-tint">{{ __('occasions.save') }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('occasions.guests.remove', [$occasion, $person]) }}" @if ($guest->hasRecord()) onsubmit="return confirm({{ Js::from(__('occasions.remove_confirm')) }})" @endif>
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="{{ $quiet }}" aria-label="{{ __('occasions.remove_person', ['name' => $words->name($person)]) }}">{{ __('occasions.remove') }}</button>
                                    </form>
                                </details>
                            </li>
                        @endforeach
                    </ul>
                @endforeach
            </section>
            <a href="{{ $pick() }}" class="inline-flex min-h-13 w-full items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised">{{ __('occasions.start') }}</a>
            @if ($count > 0)
                <a href="{{ route('occasions.print', $occasion) }}" class="-mt-3 inline-flex min-h-13 w-full items-center justify-center rounded-button border border-sage-mid bg-surface-raised px-6 text-center text-md font-medium text-sage hover:bg-sage-tint">{{ __('occasions.print') }}</a>
            @endif
            <div class="flex flex-wrap justify-center gap-x-6">
                <a href="{{ route('occasions.edit', $occasion) }}" class="{{ $quiet }}">{{ __('occasions.edit') }}</a>
                @include('occasions.delete')
                <a href="{{ route('occasions.index') }}" class="{{ $quiet }}">{{ __('occasions.back') }}</a>
            </div>
        </div>
    </div>
</x-layouts.app>
