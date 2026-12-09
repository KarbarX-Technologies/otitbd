<?php

namespace App\Support\Areas;

use App\Models\Union;
use App\Models\Upazila;
use App\Models\UpazilaOutline;

/**
 * The district, upazila and union a point (a phone's position) lies in. Ported from the
 * owner's Guptodhan (NearestUpazila). The point is used once and never stored.
 *
 * 1. The upazila whose border holds the point; else, on a river or the coast just outside
 *    every border, the upazila whose centre is closest (within 60 km, so a point abroad
 *    gives null).
 * 2. The nearest union centre among that upazila and the upazilas of its district that have
 *    no border yet (those made in 2026 were cut out of a bordered parent). The union decides
 *    the upazila, so a point in Bangra is not left in Muradnagar.
 */
class NearestArea
{
    /** Farther than this from every upazila centre is not in the country. */
    private const MAX_KM = 60.0;

    /** @return array{district: int, upazila: int, union: int|null}|null */
    public function find(float $lat, float $lng): ?array
    {
        $upazila = $this->upazila($lat, $lng);

        if ($upazila === null) {
            return null;
        }

        $candidates = Upazila::query()->where('district_id', $upazila->district_id)
            ->where(fn ($query) => $query->whereKey($upazila->id)->orWhereDoesntHave('outline'))
            ->pluck('id');

        $union = Union::query()->whereIn('upazila_id', $candidates)->whereNotNull('lat')->whereNotNull('lng')
            ->get(['id', 'upazila_id', 'lat', 'lng'])
            ->sortBy(fn (Union $union): float => self::distanceKm($lat, $lng, (float) $union->lat, (float) $union->lng))
            ->first();

        return [
            'district' => $upazila->district_id,
            'upazila' => $union->upazila_id ?? $upazila->id,
            'union' => $union?->id,
        ];
    }

    private function upazila(float $lat, float $lng): ?Upazila
    {
        $inside = UpazilaOutline::query()->around($lat, $lng)->get()
            ->first(fn (UpazilaOutline $outline): bool => $outline->contains($lat, $lng));

        if ($inside !== null) {
            return Upazila::query()->find($inside->upazila_id);
        }

        $nearest = Upazila::query()->whereNotNull('lat')->whereNotNull('lng')->get(['id', 'district_id', 'lat', 'lng'])
            ->sortBy(fn (Upazila $upazila): float => self::distanceKm($lat, $lng, (float) $upazila->lat, (float) $upazila->lng))
            ->first();

        return $nearest !== null && self::distanceKm($lat, $lng, (float) $nearest->lat, (float) $nearest->lng) <= self::MAX_KM
            ? $nearest
            : null;
    }

    /** Great-circle (haversine) distance between two points. */
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371.0 * 2 * asin(min(1.0, sqrt($a)));
    }
}
