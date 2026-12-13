<?php

namespace App\Models;

use App\Enums\CostCategory;
use Database\Factories\CostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One bill paid, shown to everyone in the public cost ledger.
 *
 * @property int $id
 * @property CostCategory $category
 * @property int $amount_paisa
 * @property Carbon $spent_on
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Cost extends Model
{
    /** @use HasFactory<CostFactory> */
    use HasFactory;

    protected $fillable = ['category', 'amount_paisa', 'spent_on', 'note'];

    protected function casts(): array
    {
        return [
            'category' => CostCategory::class,
            'amount_paisa' => 'integer',
            'spent_on' => 'date',
        ];
    }
}
