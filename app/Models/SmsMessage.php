<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One SMS sent and its cost, for the public cost ledger.
 *
 * @property int $id
 * @property string $phone
 * @property string $event
 * @property string $status
 * @property int $cost_paisa
 * @property Carbon|null $created_at
 */
class SmsMessage extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['cost_paisa' => 'integer'];
    }
}
