<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One SMS sent and its cost, for the public cost ledger.
 *
 * @property int $id
 * @property string|null $phone
 * @property string $event
 * @property string $status
 * @property int $cost_paisa
 * @property string|null $error
 * @property Carbon|null $created_at
 */
class SmsMessage extends Model
{
    public const UPDATED_AT = null;

    /** Days a record keeps its phone number; see otitbd:forget-sms-phones. */
    public const KEEP_PHONE_DAYS = 90;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['cost_paisa' => 'integer'];
    }
}
