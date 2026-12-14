<?php

namespace App\Console\Commands;

use App\Enums\DeathReportStatus;
use App\Models\DeathReportFile;
use App\Support\ClaimFiles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Deletes the papers sent with a claim 30 days after it is decided, as the claim form says,
 * and uploads that never finished after a day. The claim itself stays, without its files.
 */
#[Signature('otitbd:prune-claim-files')]
#[Description('Delete claim papers 30 days after the decision, and unfinished uploads')]
class PruneClaimFiles extends Command
{
    public function handle(): int
    {
        $deleted = 0;

        DeathReportFile::query()
            ->where(fn (Builder $query) => $query
                ->whereHas('report', fn (Builder $report) => $report
                    ->where('status', '!=', DeathReportStatus::Pending)
                    ->where('decided_at', '<', now()->subDays(ClaimFiles::KEEP_DAYS)))
                ->orWhere(fn (Builder $unfinished) => $unfinished
                    ->whereNull('uploaded_at')->where('created_at', '<', now()->subDay())))
            ->each(function (DeathReportFile $file) use (&$deleted): void {
                $file->delete();
                $deleted++;
            });

        $this->info("Deleted {$deleted} claim files.");

        return self::SUCCESS;
    }
}
