<?php

namespace App\Models;

use App\Models\Concerns\HasLocalName;
use Database\Factories\UnionFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $upazila_id
 * @property string $slug
 * @property string $name_en
 * @property string $name_bn
 * @property-read string $name
 */
#[Table(timestamps: false)]
#[Unguarded]
class Union extends Model
{
    /** @use HasFactory<UnionFactory> */
    use HasFactory, HasLocalName;

    /** @return BelongsTo<Upazila, $this> */
    public function upazila(): BelongsTo
    {
        return $this->belongsTo(Upazila::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float'];
    }
}
