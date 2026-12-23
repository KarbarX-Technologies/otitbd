<?php

namespace App\Actions;

use App\Enums\DeathReportStatus;
use App\Enums\TransferKind;
use App\Enums\Visibility;
use App\Models\DeathReport;
use App\Models\Memorial;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * An admin accepts a death report. In one step the own page becomes a memorial (no longer
 * living, with the reported death date), stays family-only, passes to the heir who reported
 * it, and drops its heir list. A report already decided is left alone; one on a page that is
 * no longer a living person's is declined (a claim waits for another page). All return false.
 *
 * A claim has no page of its own: the admin names one ($memorial). Any other report waiting on
 * that page is then declined, as this one settles it.
 */
class ApproveDeathReport
{
    public function __construct(private TransferMemorial $transfer) {}

    public function handle(DeathReport $report, User $admin, ?Memorial $memorial = null): bool
    {
        return DB::transaction(function () use ($report, $admin, $memorial): bool {
            $report = DeathReport::query()->lockForUpdate()->findOrFail($report->id);
            if ($report->status !== DeathReportStatus::Pending) {
                return false;
            }

            $memorialId = $report->is_claim ? ($memorial->id ?? $report->memorial_id) : $report->memorial_id;
            if ($memorialId === null) {
                return false;
            }
            $memorial = Memorial::query()->lockForUpdate()->findOrFail($memorialId);

            if (! $memorial->isOwnPageWhileAlive()) {
                // A claim pointed at the wrong page stays waiting for the admin to pick again.
                if (! $report->is_claim) {
                    $report->update(['status' => DeathReportStatus::Declined, 'decided_by' => $admin->id, 'decided_at' => now()]);
                }

                return false;
            }

            DeathReport::query()->where('memorial_id', $memorial->id)->whereKeyNot($report->id)
                ->where('status', DeathReportStatus::Pending)
                ->update(['status' => DeathReportStatus::Declined, 'decided_by' => $admin->id, 'decided_at' => now()]);

            $memorial->fill([
                'is_living' => false,
                'living_consent_at' => null,
                'death_date' => $report->death_date,
                'death_precision' => $report->death_precision,
                'visibility' => Visibility::Family,
            ])->save();
            $memorial->heirs()->delete();
            if ($report->reporter !== null) {
                $this->transfer->handle($memorial, $report->reporter, TransferKind::Death, $admin);
            }

            $report->update([
                'memorial_id' => $memorial->id,
                'status' => DeathReportStatus::Approved,
                'decided_by' => $admin->id,
                'decided_at' => now(),
            ]);

            return true;
        });
    }
}
