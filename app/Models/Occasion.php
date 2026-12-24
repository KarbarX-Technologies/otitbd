<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\OccasionFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A private guest list, such as a wedding, picked from one page's family tree. Only the person
 * who made it may see it.
 *
 * @property int $id
 * @property string $slug
 * @property int $user_id
 * @property int $memorial_id
 * @property string $name
 * @property CarbonImmutable|null $held_on
 * @property string|null $note
 */
#[Unguarded]
class Occasion extends Model
{
    /** @use HasFactory<OccasionFactory> */
    use HasFactory;

    public const MAX_PER_USER = 50;

    protected static function booted(): void
    {
        static::creating(function (Occasion $occasion): void {
            $occasion->slug ??= Str::lower((string) Str::ulid());
        });
    }

    /** ১২ ফেব্রুয়ারি ২০২৭, in Western digits; empty when no date was given. */
    public function day(): string
    {
        return $this->held_on?->locale(app()->getLocale())->translatedFormat('j F Y') ?? '';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }

    /** @return HasMany<OccasionGuest, $this> */
    public function guests(): HasMany
    {
        return $this->hasMany(OccasionGuest::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['name' => 'encrypted', 'held_on' => 'immutable_date', 'note' => 'encrypted'];
    }
}
