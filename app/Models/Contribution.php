<?php

namespace App\Models;

use App\Enums\ContributionMethod;
use App\Enums\ContributionStatus;
use App\Support\ClaimFiles;
use Database\Factories\ContributionFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A gift someone reports sending by bKash or bank transfer. Only an approved gift reaches the
 * public ledger, and there never with the sender's number, the transaction id or the receipt;
 * the giver's name only when they asked for it to be shown.
 *
 * @property int $id
 * @property int|null $memorial_id
 * @property ContributionMethod $method
 * @property string|null $sender_phone
 * @property int $amount_paisa
 * @property string $transaction_id
 * @property string|null $donor_name
 * @property bool $show_name
 * @property ContributionStatus $status
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $receipt_disk
 * @property string|null $receipt_path
 * @property string|null $receipt_mime
 * @property Carbon|null $receipt_uploaded_at
 * @property Carbon $created_at
 */
#[Unguarded]
class Contribution extends Model
{
    /** @use HasFactory<ContributionFactory> */
    use HasFactory;

    /** Folder for receipts in the private store, beside the claim papers. */
    public const RECEIPT_FOLDER = 'receipts';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending', 'show_name' => false];

    protected static function booted(): void
    {
        static::deleting(fn (Contribution $gift) => $gift->deleteReceipt());
    }

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }

    /**
     * @param  Builder<Contribution>  $query
     * @return Builder<Contribution>
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', ContributionStatus::Approved);
    }

    /**
     * @param  Builder<Contribution>  $query
     * @return Builder<Contribution>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', ContributionStatus::Pending);
    }

    /** The name the ledger may show: only one the giver asked to have shown. */
    public function publicName(): ?string
    {
        return $this->show_name && filled($this->donor_name) ? $this->donor_name : null;
    }

    /** Removes the receipt file and forgets it; the gift itself stays. */
    public function deleteReceipt(): void
    {
        if ($this->receipt_path !== null && $this->receipt_disk !== null) {
            ClaimFiles::disk($this->receipt_disk)->delete($this->receipt_path);
        }

        if ($this->exists && $this->receipt_path !== null) {
            $this->forceFill(['receipt_disk' => null, 'receipt_path' => null, 'receipt_mime' => null, 'receipt_uploaded_at' => null])->saveQuietly();
        }
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'method' => ContributionMethod::class,
            'status' => ContributionStatus::class,
            'amount_paisa' => 'integer',
            'show_name' => 'boolean',
            'decided_at' => 'datetime',
            'receipt_uploaded_at' => 'datetime',
        ];
    }
}
