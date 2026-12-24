<?php

namespace App\Models;

use Database\Factories\OccasionGuestFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone from the tree on a guest list. Their name, relation and number are read from the tree
 * each time, so its rules about who sees what always apply.
 *
 * @property int $id
 * @property int $occasion_id
 * @property int $person_id
 * @property string|null $note
 * @property bool $came
 */
#[Unguarded]
class OccasionGuest extends Model
{
    /** @use HasFactory<OccasionGuestFactory> */
    use HasFactory;

    /** Something would be lost with them: taking them off the list asks first. */
    public function hasRecord(): bool
    {
        return $this->came || filled($this->note);
    }

    /** @return BelongsTo<Occasion, $this> */
    public function occasion(): BelongsTo
    {
        return $this->belongsTo(Occasion::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['note' => 'encrypted', 'came' => 'boolean'];
    }
}
