<?php

namespace App\Models;

use App\Enums\CostCategory;
use App\Enums\CostRepeat;
use Database\Factories\RecurringCostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A bill that comes back every month or year. On each due date it is added to the costs
 * table; changing the amount affects only the entries added after the change.
 *
 * @property int $id
 * @property CostCategory $category
 * @property int $amount_paisa
 * @property CostRepeat $every
 * @property Carbon $next_due_on
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class RecurringCost extends Model
{
    /** @use HasFactory<RecurringCostFactory> */
    use HasFactory;

    protected $fillable = ['category', 'amount_paisa', 'every', 'next_due_on', 'note'];

    protected function casts(): array
    {
        return [
            'category' => CostCategory::class,
            'amount_paisa' => 'integer',
            'every' => CostRepeat::class,
            'next_due_on' => 'date',
        ];
    }
}
