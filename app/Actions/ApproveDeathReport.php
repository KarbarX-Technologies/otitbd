<?php

namespace App\Actions;

use App\Enums\DeathReportStatus;
use App\Enums\Visibility;
use App\Models\DeathReport;
use App\Models\Memorial;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * An admin accepts a death report. In one step the own page becomes a memorial (no longer
 * living, with the reported death date), stays family-only, passes to the heir who reported
 * it, and drops its heir list. A report already decided is left alone; one on a page that is
 * no longer a living person's is declined. Both return false.
 */
class ApproveDeathReport
{
    public function handle(DeathReport $report, User $admin): bool
    {
        return DB::transaction(function () use ($report, $admin): bool {
            $report = DeathReport::query()->lockForUpdate()->findOrFail($report->id);
            $memorial = Memorial::query()->lockForUpdate()->findOrFail($report->memorial_id);

            if ($report->status !== DeathReportStatus::Pending) {
                return false;
            }
            if (! $memorial->isOwnPageWhileAlive()) {
                $report->update(['status' => DeathReportStatus::Declined, 'decided_by' => $admin->id, 'decided_at' => now()]);

                return false;
            }

            $memorial->fill([
                'is_living' => false,
                'living_consent_at' => null,
                'death_date' => $report->death_date,
                'death_precision' => $report->death_precision,
                'visibility' => Visibility::Family,
                'owner_id' => $report->reporter_id ?? $memorial->owner_id,
            ])->save();
            $memorial->heirs()->delete();

            $report->update(['status' => DeathReportStatus::Approved, 'decided_by' => $admin->id, 'decided_at' => now()]);

            return true;
        });
    }
}
