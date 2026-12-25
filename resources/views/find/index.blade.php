@php
    use App\Support\Numerals;
    use App\Support\RelativeSearch;

    $rows = array_slice($found, 0, RelativeSearch::MOST);
    $more = count($found) - count($rows);
@endphp
<x-layouts.app :title="__('find.title')" :noindex="true" mood="still">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <h1 class="text-center font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __('find.title') }}</h1>
            @include('find.form')
            @if (session('status'))
                <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 leading-[1.7] text-ink">{{ session('status') }}</p>
            @endif
            @error('phone')
                <p role="alert" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 leading-[1.7] text-ink">{{ $message }}</p>
            @enderror
            @if ($typed !== null)
                <div role="status" class="contents">
                    @if ($isShort)
                        <p class="text-center leading-[1.7]">{{ __('find.short') }}</p>
                    @elseif ($isBadNumber ?? false)
                        <p class="text-center leading-[1.7]">{{ __('find.bad_number') }}</p>
                    @elseif (! $knowsYou)
                        <div class="glass sheet flex flex-col gap-4">
                            <p class="leading-[1.7]">{{ __('find.who_are_you') }}</p>
                            <a href="{{ route('my.family') }}" class="inline-flex min-h-12 w-full items-center justify-center rounded-button border border-sage-mid px-6 text-center text-ui font-medium text-sage hover:bg-sage-tint">{{ __('tree.menu') }}</a>
                        </div>
                    @elseif ($rows === [] && isset($phone))
                        <div class="glass sheet flex flex-col gap-4">
                            @if ($whyNotAsk !== null)
                                <p class="leading-[1.7]">{{ __('find.cannot_ask_'.$whyNotAsk) }}</p>
                                @if ($whyNotAsk === 'phone')
                                    <a href="{{ route('account.edit') }}" class="inline-flex min-h-12 w-full items-center justify-center rounded-button border border-sage-mid px-6 text-center text-ui font-medium text-sage hover:bg-sage-tint">{{ __('account.link') }}</a>
                                @endif
                            @else
                                <p class="leading-[1.7]">{{ __('find.ask_text') }}</p>
                                <p class="leading-[1.7] wrap-anywhere">{{ __('find.ask_shows', ['name' => $yourName, 'phone' => Numerals::localize($yourPhone, app()->getLocale())]) }}</p>
                                <form method="POST" action="{{ route('find.asks.store') }}">
                                    @csrf
                                    <input type="hidden" name="phone" value="{{ $phone }}">
                                    <button type="submit" class="inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark">{{ __('find.ask') }}</button>
                                </form>
                            @endif
                        </div>
                    @elseif ($rows === [])
                        <p class="text-center leading-[1.7]">{{ __('find.nobody') }}</p>
                    @else
                        <ul class="glass sheet flex flex-col divide-y divide-line">
                            @foreach ($rows as $row)
                                <li>
                                    <a href="{{ $row['hasWay'] ? route('find.way', $row['person']->slug) : route('people.show', $row['person']) }}" class="group flex min-h-16 items-center justify-between gap-4 py-3">
                                        <span class="flex min-w-0 flex-col">
                                            <span class="font-serif text-lg font-medium text-ink wrap-anywhere group-hover:text-sage">{{ $row['shown']->name }}</span>
                                            <span class="text-meta leading-[1.6] text-muted">{{ __('find.yours', ['relation' => $row['relation']]) }}@unless ($row['shown']->is_living) <x-life-years :memorial="$row['shown']" class="before:content-['·_']" />@endunless</span>
                                        </span>
                                        <x-icon name="chevron-right" class="size-5 shrink-0 text-sage" />
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        @if ($more > 0)
                            <p class="text-center text-meta leading-[1.6] text-muted">{{ __('tree.search_more', ['count' => Numerals::localize($more, app()->getLocale())]) }}</p>
                        @endif
                    @endif
                </div>
            @endif

            @if (count($agreed ?? []) > 0)
                <section class="glass sheet flex flex-col gap-2" aria-labelledby="agreed-heading">
                    <h2 id="agreed-heading" class="font-serif text-xl font-medium text-ink">{{ __('find.agreed') }}</h2>
                    <ul class="flex flex-col divide-y divide-line">
                        @foreach ($agreed as ['id' => $id, 'row' => $row])
                            <li class="flex items-center justify-between gap-4 py-3">
                                @if ($row)
                                    <a href="{{ route('find.way', $row['person']->slug) }}" class="group flex min-h-11 min-w-0 flex-col justify-center">
                                        <span class="font-serif text-lg font-medium text-ink wrap-anywhere group-hover:text-sage">{{ $row['shown']->name }}</span>
                                        <span class="text-meta leading-[1.6] text-muted">{{ __('find.yours', ['relation' => $row['relation']]) }}</span>
                                    </a>
                                @else
                                    <span class="text-meta leading-[1.6] text-muted">{{ __('find.no_way_now') }}</span>
                                @endif
                                @include('find.stop', ['label' => 'find.stop'])
                            </li>
                        @endforeach
                    </ul>
                    <p class="text-meta leading-[1.6] text-muted">{{ __('find.stop_note') }}</p>
                </section>
            @endif

            @if (count($asked ?? []) > 0)
                <section class="glass sheet flex flex-col gap-2" aria-labelledby="asked-heading">
                    <h2 id="asked-heading" class="font-serif text-xl font-medium text-ink">{{ __('find.asked_heading') }}</h2>
                    <ul class="flex flex-col divide-y divide-line">
                        @foreach ($asked as ['id' => $id, 'phone' => $number])
                            <li class="flex items-center justify-between gap-4 py-3">
                                <span class="flex min-w-0 flex-col">
                                    <span class="text-lg font-medium text-ink">{{ Numerals::localize($number, app()->getLocale()) }}</span>
                                    <span class="text-meta leading-[1.6] text-muted">{{ __('find.waiting') }}</span>
                                </span>
                                @include('find.stop', ['label' => 'find.take_back'])
                            </li>
                        @endforeach
                    </ul>
                    <p class="text-meta leading-[1.6] text-muted">{{ __('find.asked_note') }}</p>
                </section>
            @endif
        </div>
    </div>
</x-layouts.app>
