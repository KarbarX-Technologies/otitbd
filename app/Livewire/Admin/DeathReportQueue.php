<?php

namespace App\Livewire\Admin;

use App\Actions\ApproveDeathReport;
use App\Enums\DeathReportStatus;
use App\Models\DeathReport;
use App\Models\MemorialHeir;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Death reports from heirs (or owners), for an admin to check: approve turns the own page into
 * a memorial owned by the reporter; decline leaves the page as it is.
 */
class DeathReportQueue extends Component
{
    /** How many decided reports to list, newest first. */
    private const DECIDED_LIMIT = 30;

    public function mount(): void
    {
        Gate::authorize('admin');
    }

    /** A report already decided, or on a page no longer living, is left as it is. */
    public function approve(int $id, ApproveDeathReport $approve): void
    {
        Gate::authorize('admin');
        $report = DeathReport::query()->find($id);
        $admin = Auth::user();

        if ($report !== null && $admin !== null) {
            $approve->handle($report, $admin);
        }
    }

    public function decline(int $id): void
    {
        Gate::authorize('admin');

        DeathReport::query()->whereKey($id)->where('status', DeathReportStatus::Pending)
            ->update(['status' => DeathReportStatus::Declined, 'decided_by' => Auth::id(), 'decided_at' => now()]);
    }

    public function render(): View
    {
        $pending = DeathReport::query()->where('status', DeathReportStatus::Pending)
            ->with(['memorial', 'reporter'])->oldest('id')->get();

        // What the owner wrote about each reporter's number ("বড় ছেলে"), for the admin to check.
        $heirNotes = MemorialHeir::query()
            ->whereIn('memorial_id', $pending->pluck('memorial_id'))
            ->whereIn('phone', $pending->pluck('reporter.phone')->filter())
            ->get()->mapWithKeys(fn (MemorialHeir $heir) => [$heir->memorial_id.'|'.$heir->phone => $heir->note ?? '']);

        return view('livewire.admin.death-report-queue', [
            'pending' => $pending,
            'heirNotes' => $heirNotes,
            'decided' => DeathReport::query()->where('status', '!=', DeathReportStatus::Pending)
                ->with('memorial')->latest('decided_at')->limit(self::DECIDED_LIMIT)->get(),
        ]);
    }

    /** Waiting reports, for the admin menu. */
    public static function waitingCount(): int
    {
        return DB::table('death_reports')->where('status', DeathReportStatus::Pending->value)->count();
    }
}
