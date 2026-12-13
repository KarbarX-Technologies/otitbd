<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\Memorial;
use Illuminate\View\View;

/**
 * Every district, grouped by division, with how many pages anyone may find there. Only
 * publicly listed pages are counted, the same pages search shows.
 */
class DistrictController extends Controller
{
    public function __invoke(): View
    {
        $counts = Memorial::query()
            ->publiclyListed()
            ->whereNotNull('district_id')
            ->groupBy('district_id')
            ->selectRaw('district_id, count(*) as total')
            ->pluck('total', 'district_id')
            ->map(fn (mixed $total): int => (int) $total);

        $divisions = District::query()
            ->orderByName()
            ->get()
            ->groupBy('division')
            ->sortBy(fn ($districts, string $division): string => __('districts.division.'.$division));

        return view('districts', ['divisions' => $divisions, 'counts' => $counts]);
    }
}
