<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * An upazila's border (geoBoundaries ADM3: BBS and OCHA ROAP, CC BY 3.0 IGO).
 * Ported from the owner's Guptodhan (GeoUpazilaOutline).
 *
 * @property int $id
 * @property int $upazila_id
 * @property list<list<list<array{0: float, 1: float}>>> $polygons GeoJSON MultiPolygon coordinates, [longitude, latitude]
 */
#[Table(timestamps: false)]
#[Unguarded]
class UpazilaOutline extends Model
{
    /**
     * Borders whose surrounding box holds the point: a handful at most.
     *
     * @param  Builder<UpazilaOutline>  $query
     * @return Builder<UpazilaOutline>
     */
    public function scopeAround(Builder $query, float $lat, float $lng): Builder
    {
        return $query->where('min_lat', '<=', $lat)->where('max_lat', '>=', $lat)
            ->where('min_lng', '<=', $lng)->where('max_lng', '>=', $lng);
    }

    /**
     * Is the point inside this border? Ray casting: a line from the point crosses a shape's
     * edges an odd number of times only when the point is inside. Every ring counts, so a
     * hole (a ring inside the shape) is outside again.
     */
    public function contains(float $lat, float $lng): bool
    {
        foreach ($this->polygons as $rings) {
            $inside = false;

            foreach ($rings as $ring) {
                $count = count($ring);

                for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
                    [$xi, $yi] = $ring[$i];
                    [$xj, $yj] = $ring[$j];

                    if (($yi > $lat) !== ($yj > $lat) && $lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi) {
                        $inside = ! $inside;
                    }
                }
            }

            if ($inside) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['polygons' => 'array'];
    }
}
