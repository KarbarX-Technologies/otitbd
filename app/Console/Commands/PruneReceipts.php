<?php

namespace App\Console\Commands;

use App\Enums\ContributionStatus;
use App\Models\Contribution;
use App\Support\ClaimFiles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Deletes the receipt sent with a gift 30 days after the gift is decided, as the form says,
 * and receipts whose upload never finished after a day. The gift itself stays.
 */
#[Signature('otitbd:prune-receipts')]
#[Description('Delete gift receipts 30 days after the decision, and unfinished uploads')]
class PruneReceipts extends Command
{
    public function handle(): int
    {
        $deleted = 0;

        Contribution::query()
            ->whereNotNull('receipt_path')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $decided) => $decided
                    ->where('status', '!=', ContributionStatus::Pending)
                    ->where('decided_at', '<', now()->subDays(ClaimFiles::KEEP_DAYS)))
                ->orWhere(fn (Builder $unfinished) => $unfinished
                    ->whereNull('receipt_uploaded_at')->where('updated_at', '<', now()->subDay())))
            ->each(function (Contribution $gift) use (&$deleted): void {
                $gift->deleteReceipt();
                $deleted++;
            });

        $this->info("Deleted {$deleted} receipts.");

        return self::SUCCESS;
    }
}
