<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\Union;
use App\Models\Upazila;
use App\Support\Search\MemorialSearch;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Search results (GET /search). The form is a plain GET form, so a search is a link that
 * can be shared or bookmarked. Only publicly listed pages are found (MemorialSearch).
 */
class SearchController extends Controller
{
    private const int PER_PAGE = 20;

    public function __invoke(Request $request, MemorialSearch $search): View
    {
        $text = mb_substr(trim($request->string('q')->toString()), 0, 200);
        $village = mb_substr(trim($request->string('village')->toString()), 0, 100);
        [$district, $upazila, $union] = $this->area($request);

        $asked = $text !== '' || $village !== '' || $district !== null;

        $results = $search->query($text, $district?->id, $upazila?->id, $union?->id, $village)
            ->with(['district', 'upazila', 'union', 'portrait'])
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $place = collect([$union, $upazila, $district])->filter()->map->name->implode(', ');

        return view('search', compact('text', 'village', 'district', 'upazila', 'union', 'asked', 'results', 'place'));
    }

    /**
     * The chosen areas, each kept only if it lies in the one above (a typed or stale link may not).
     *
     * @return array{0: District|null, 1: Upazila|null, 2: Union|null}
     */
    private function area(Request $request): array
    {
        $id = fn (string $key): ?int => ctype_digit((string) $request->query($key)) ? (int) $request->query($key) : null;

        $district = ($districtId = $id('district')) !== null ? District::query()->find($districtId) : null;
        $upazila = $district !== null && ($upazilaId = $id('upazila')) !== null
            ? Upazila::query()->where('district_id', $district->id)->find($upazilaId) : null;
        $union = $upazila !== null && ($unionId = $id('union')) !== null
            ? Union::query()->where('upazila_id', $upazila->id)->find($unionId) : null;

        return [$district, $upazila, $union];
    }
}
