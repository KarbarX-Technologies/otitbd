<?php

namespace App\Livewire\Admin;

use App\Actions\ApproveDeathReport;
use App\Enums\DeathReportStatus;
use App\Models\DeathReport;
use App\Models\Memorial;
use App\Models\MemorialHeir;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Death reports from heirs (or owners), for an admin to check: approve turns the own page into
 * a memorial owned by the reporter; decline leaves the page as it is. A claim has no page yet:
 * the page whose account has the claimed phone is suggested, or the admin pastes a page link.
 */
class DeathReportQueue extends Component
{
    /** How many decided reports to list, newest first. */
    private const DECIDED_LIMIT = 30;

    /** @var array<int, string> A page link or address typed for a claim, by report id. */
    public array $pageFor = [];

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
        if ($report === null || $admin === null) {
            return;
        }

        $memorial = null;
        if ($report->is_claim) {
            $typed = trim($this->pageFor[$id] ?? '');
            $memorial = $typed !== '' ? $this->pageFromLink($typed) : self::suggestedPages(collect([$report]))->get($report->id);
            if ($memorial === null) {
                $this->addError("pageFor.$id", __('admin.death_reports.page_not_found'));

                return;
            }
        }

        if (! $approve->handle($report, $admin, $memorial) && $report->is_claim) {
            $this->addError("pageFor.$id", __('admin.death_reports.page_not_living'));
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
            ->with(['memorial', 'reporter', 'files' => fn ($query) => $query->whereNotNull('uploaded_at')])->oldest('id')->get();

        // What the owner wrote about each reporter's number ("বড় ছেলে"), for the admin to check.
        $heirNotes = MemorialHeir::query()
            ->whereIn('memorial_id', $pending->pluck('memorial_id'))
            ->whereIn('phone', $pending->pluck('reporter.phone')->filter())
            ->get()->mapWithKeys(fn (MemorialHeir $heir) => [$heir->memorial_id.'|'.$heir->phone => $heir->note ?? '']);

        return view('livewire.admin.death-report-queue', [
            'pending' => $pending,
            'suggested' => self::suggestedPages($pending->where('is_claim', true)),
            'heirNotes' => $heirNotes,
            'decided' => DeathReport::query()->where('status', '!=', DeathReportStatus::Pending)
                ->with('memorial')->latest('decided_at')->limit(self::DECIDED_LIMIT)->get(),
        ]);
    }

    /**
     * For each claim, the own page (living) whose account has the claimed phone, if any.
     *
     * @param  Collection<int, DeathReport>  $claims
     * @return Collection<int, Memorial>
     */
    private static function suggestedPages(Collection $claims): Collection
    {
        $phones = $claims->pluck('claimed_phone')->filter()->unique();
        if ($phones->isEmpty()) {
            return collect();
        }

        $pages = Memorial::query()->whereNotNull('subject_user_id')->where('is_living', true)
            ->whereHas('subject', fn ($query) => $query->whereIn('phone', $phones))
            ->with('subject:id,phone')->get()
            ->keyBy(fn (Memorial $page) => (string) $page->subject?->phone);

        return $claims->mapWithKeys(fn (DeathReport $claim) => [$claim->id => $pages->get((string) $claim->claimed_phone)])->filter();
    }

    /** A page from its link (…/m/<slug>…) or its bare address. */
    private function pageFromLink(string $typed): ?Memorial
    {
        $path = (string) (parse_url($typed, PHP_URL_PATH) ?? $typed);
        $slug = preg_match('#(?:^|/m/)([a-z0-9]{10,})(?:/|$)#', $path, $match) === 1 ? $match[1] : $path;

        return Memorial::query()->where('slug', $slug)->first();
    }

    /** Waiting reports, for the admin menu. */
    public static function waitingCount(): int
    {
        return DB::table('death_reports')->where('status', DeathReportStatus::Pending->value)->count();
    }
}
