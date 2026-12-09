@props(['memorial', 'tone' => 0])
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
    $places = collect([
        'village' => $memorial->village,
        'union' => $memorial->union?->name,
        'upazila' => $memorial->upazila?->name,
        'district' => $memorial->district?->name,
    ])->filter();
@endphp
<a href="{{ route('memorials.show', $memorial->slug) }}"
    class="flex flex-col gap-3.5 rounded-card border border-line bg-surface p-4 text-body shadow-card hover:border-sage-mid md:flex-row md:items-center md:gap-6 md:p-5">
    <span class="flex items-start gap-3.5 md:contents">
        <x-portrait-placeholder :tone="$tone" class="w-19 rounded-[10px] md:w-23 md:rounded-field" />
        <span class="flex min-w-0 flex-col gap-0.5 md:hidden">
            <span class="font-serif text-[19px] leading-normal font-medium text-ink">{{ $memorial->name }}</span>
            @if ($years !== '')
                <span class="text-ui leading-[1.6] tracking-[0.02em] text-gold">@digits($years)</span>
            @endif
        </span>
    </span>

    <span class="flex min-w-0 flex-col gap-2.5 md:flex-1">
        <span class="hidden flex-wrap items-baseline justify-between gap-x-5 md:flex">
            <span class="font-serif text-[22px] leading-normal font-medium text-ink">{{ $memorial->name }}</span>
            @if ($years !== '')
                <span class="text-md leading-[1.6] tracking-[0.02em] whitespace-nowrap text-gold">@digits($years)</span>
            @endif
        </span>

        @if ($places->isNotEmpty())
            <dl class="grid grid-cols-2 gap-x-4 gap-y-2 border-t border-line pt-3 md:grid-cols-[repeat(auto-fit,minmax(min(130px,100%),1fr))] md:gap-x-5 md:pt-2.5">
                @foreach ($places as $level => $place)
                    <div class="flex min-w-0 flex-col">
                        <dt class="text-[14px] leading-[1.45] text-muted">{{ __("search.$level") }}</dt>
                        <dd class="text-ui leading-[1.55] break-words text-ink">{{ $place }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </span>
</a>
