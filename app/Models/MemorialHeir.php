<?php

namespace App\Models;

use Database\Factories\MemorialHeirFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone the owner of their own page named as an heir, by phone. Shown to the owner only.
 *
 * @property int $id
 * @property int $memorial_id
 * @property string $phone
 * @property string|null $note
 */
#[Unguarded]
class MemorialHeir extends Model
{
    /** @use HasFactory<MemorialHeirFactory> */
    use HasFactory;

    /** The most heirs one page may name. */
    public const MAX_PER_PAGE = 5;

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }
}
