{{-- The guest list on A4 paper. It has relatives' numbers on it, so only its maker opens it. --}}
@php
    use App\Support\Phone;

    $cell = 'border border-ink/40 px-1.5 py-2 sm:px-2.5 align-top';
    $link = 'inline-flex min-h-12 items-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $occasion->name }} · OtitBD</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>@page { size: A4; margin: 14mm; }</style>
</head>
<body class="px-4 py-6 print:bg-white print:p-0">
    <div class="mx-auto flex w-full max-w-190 flex-col gap-5 print:max-w-none">
        <div class="flex flex-wrap items-center justify-center gap-x-5 gap-y-1 print:hidden">
            <button type="button" onclick="window.print()" class="inline-flex min-h-12 cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-ui font-medium text-white hover:bg-sage-dark">{{ __('occasions.print') }}</button>
            <a href="{{ route('occasions.print', [$occasion, ...($notes === null ? ['notes' => 1] : [])]) }}" class="{{ $link }}">{{ __($notes === null ? 'occasions.with_notes' : 'occasions.without_notes') }}</a>
            <a href="{{ route('occasions.show', $occasion) }}" class="{{ $link }}">{{ __('family.back') }}</a>
            <p class="w-full text-center text-meta leading-[1.6] text-muted">{{ __('occasions.paper_note') }}</p>
        </div>
        <div>
            <h1 class="font-serif text-[26px] leading-normal font-medium wrap-anywhere text-ink">{{ $occasion->name }}</h1>
            <p class="text-ink">@digits(implode(' · ', array_filter([$occasion->day(), $words->count('occasions.guests', $count)])))</p>
            @if ($notes !== null && $occasion->note)
                <p class="mt-1 leading-[1.7] wrap-anywhere whitespace-pre-line text-ink">{{ $occasion->note }}</p>
            @endif
        </div>
        @foreach ([...$groups->all(), 'others' => null] as $side => $guests)
            <table class="w-full table-fixed border-collapse text-left text-[15px] leading-[1.5] text-ink">
                @if ($side !== '')
                    <caption class="pb-1.5 text-left text-ui font-semibold break-after-avoid">{{ __($side === 'others' ? 'occasions.others' : 'occasions.sides.'.$side) }}</caption>
                @endif
                <colgroup><col class="w-8 sm:w-10"><col><col class="w-[26%] sm:w-[28%]"><col class="w-[33%] sm:w-[30%]"></colgroup>
                <thead>
                    <tr>
                        <td class="{{ $cell }}"></td>
                        @foreach (['name', 'relation', 'phone'] as $column)
                            <th scope="col" class="{{ $cell }} font-semibold">{{ __('occasions.col_'.$column) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @if ($guests === null)
                        @for ($i = 0; $i < 10; $i++)
                            <tr data-blank-row class="h-10 break-inside-avoid"><td class="{{ $cell }}"><span class="mt-0.5 block size-4 border border-ink"></span></td><td class="{{ $cell }}"></td><td class="{{ $cell }}"></td><td class="{{ $cell }}"></td></tr>
                        @endfor
                    @else
                        @foreach ($guests as $person)
                            @php($phone = $tree->phoneOf($person))
                            <tr class="break-inside-avoid">
                                <td class="{{ $cell }}"><span class="mt-0.5 block size-4 border border-ink"></span></td>
                                <td class="{{ $cell }} wrap-anywhere">
                                    <span class="font-semibold">{{ $words->name($person) }}</span>
                                    @if ($notes?->get($person->id))
                                        <span class="block text-label whitespace-pre-line">{{ $notes[$person->id] }}</span>
                                    @endif
                                </td>
                                <td class="{{ $cell }} wrap-anywhere">{{ $words->label($person) }}</td>
                                <td class="{{ $cell }}" @if (! $phone) data-no-phone @endif>@if ($phone)@digits(Phone::local($phone))@endif</td>
                            </tr>
                        @endforeach
                    @endif
                </tbody>
            </table>
        @endforeach
    </div>
</body>
</html>
