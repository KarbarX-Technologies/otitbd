<?php

namespace App\Models;

use App\Models\Concerns\HasLocalName;
use Database\Factories\DistrictFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $slug
 * @property string $name_en
 * @property string $name_bn
 * @property string $division
 * @property-read string $name
 */
#[Table(timestamps: false)]
#[Unguarded]
class District extends Model
{
    /** @use HasFactory<DistrictFactory> */
    use HasFactory, HasLocalName;

    /** @return HasMany<Upazila, $this> */
    public function upazilas(): HasMany
    {
        return $this->hasMany(Upazila::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['aliases' => 'array', 'lat' => 'float', 'lng' => 'float'];
    }
}
