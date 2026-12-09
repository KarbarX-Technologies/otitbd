<?php

namespace App\Models;

use App\Models\Concerns\HasLocalName;
use Database\Factories\UpazilaFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An upazila, or a city thana (a thana has no unions).
 *
 * @property int $id
 * @property int $district_id
 * @property string $slug
 * @property string $name_en
 * @property string $name_bn
 * @property float|null $lat
 * @property float|null $lng
 * @property-read string $name
 */
#[Table(timestamps: false)]
#[Unguarded]
class Upazila extends Model
{
    /** @use HasFactory<UpazilaFactory> */
    use HasFactory, HasLocalName;

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /** @return HasMany<Union, $this> */
    public function unions(): HasMany
    {
        return $this->hasMany(Union::class);
    }

    /** @return HasOne<UpazilaOutline, $this> */
    public function outline(): HasOne
    {
        return $this->hasOne(UpazilaOutline::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['aliases' => 'array', 'lat' => 'float', 'lng' => 'float'];
    }
}
