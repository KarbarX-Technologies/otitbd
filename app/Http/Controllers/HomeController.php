<?php

namespace App\Http\Controllers;

use App\Enums\DatePrecision;
use App\Models\District;
use App\Models\Memorial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Home page: today's anniversaries ("আজ স্মরণে") and the newest pages, both only from pages
 * anyone may find.
 */
class HomeController extends Controller
{
    public function __invoke(): View
    {
        $today = now(config('app.display_timezone'));

        return view('home', [
            'today' => $this->rememberedToday($today),
            'recent' => Memorial::query()->publiclyListed()->with('district')->latest()->limit(6)->get()
                ->map(fn (Memorial $memorial): array => $this->person($memorial))->all(),
            'districts' => $this->featuredDistricts(),
        ]);
    }

    /**
     * Public pages whose family chose "আজ স্মরণে", born or died on this day and month.
     * Only dates known to the day count. In a year without 29 February, the 28th shows those too.
     *
     * @return list<array{slug: string, name: string, village: ?string, district: ?string, born: ?int, died: ?int, anniversary: ?string}>
     */
    private function rememberedToday(Carbon $today): array
    {
        $days = $today->month === 2 && $today->day === 28 && ! $today->isLeapYear() ? [28, 29] : [$today->day];

        $onThisDay = fn (string $column): \Closure => fn (Builder $query) => $query
            ->where($column.'_precision', DatePrecision::Day)
            ->whereMonth($column.'_date', $today->month)
            ->where(fn (Builder $query) => collect($days)->each(fn (int $day) => $query->orWhereDay($column.'_date', $day)));

        return Memorial::query()->publiclyListed()
            ->where('show_on_anniversary', true)
            ->where(fn (Builder $query) => $query->where($onThisDay('birth'))->orWhere($onThisDay('death')))
            ->with('district')->orderBy('name_bn')->limit(8)->get()
            ->map(function (Memorial $memorial) use ($today, $days): array {
                $diedToday = $memorial->death_precision === DatePrecision::Day && $memorial->death_date !== null
                    && $memorial->death_date->month === $today->month && in_array($memorial->death_date->day, $days, true);

                return $this->person($memorial, $diedToday ? 'death' : 'birth');
            })->all();
    }

    /**
     * A few districts to start from, in this order; search filters by their id.
     *
     * @return list<District>
     */
    private function featuredDistricts(): array
    {
        $slugs = ['barishal', 'cumilla', 'rangpur', 'sylhet', 'jashore', 'mymensingh', 'pabna', 'chattogram'];
        $districts = District::query()->whereIn('slug', $slugs)->get()->keyBy('slug');

        return array_values(array_filter(array_map(fn (string $slug): ?District => $districts->get($slug), $slugs)));
    }

    /**
     * What a person card shows.
     *
     * @return array{slug: string, name: string, village: ?string, district: ?string, born: ?int, died: ?int, anniversary: ?string}
     */
    private function person(Memorial $memorial, ?string $anniversary = null): array
    {
        return [
            'slug' => $memorial->slug,
            'name' => $memorial->name,
            'village' => $memorial->village,
            'district' => $memorial->district?->name,
            'born' => $memorial->birth_year,
            'died' => $memorial->death_year,
            'anniversary' => $anniversary,
        ];
    }
}
