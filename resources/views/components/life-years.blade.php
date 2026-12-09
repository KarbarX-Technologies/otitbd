@props(['memorial'])
@php
    use App\Enums\DatePrecision;

    $year = fn (?int $year, ?DatePrecision $precision): ?string => $year === null ? null
        : ($precision === DatePrecision::About ? __('search.about_year', ['year' => $year]) : (string) $year);
    [$born, $died] = [$year($memorial->birth_year, $memorial->birth_precision), $year($memorial->death_year, $memorial->death_precision)];
    $years = match (true) {
        $born !== null && $died !== null => $born.' – '.$died,
        $died !== null => __('search.died_year', ['year' => $died]),
        $born !== null => __('search.born_year', ['year' => $born]),
        default => '',
    };
@endphp
@if ($years !== '')
    <span {{ $attributes }}>@digits($years)</span>
@endif
