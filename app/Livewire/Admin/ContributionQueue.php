<?php

namespace App\Livewire\Admin;

use App\Enums\ContributionStatus;
use App\Models\Contribution;
use App\Support\Numerals;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Reported gifts, which an admin checks against the bKash or bank statement. Approving puts
 * the gift on the public ledger and, for a page's gift, may move the page's "funded until"
 * year to the one the admin types. A gift is decided once.
 */
class ContributionQueue extends Component
{
    /** How many decided gifts to list, newest first. */
    private const DECIDED_LIMIT = 50;

    /** Furthest a page may be funded ahead, in years. */
    private const MAX_YEARS_AHEAD = 200;

    /**
     * The "funded until" year typed for each waiting page gift, by gift id.
     *
     * @var array<int|string, string>
     */
    public array $fundedUntil = [];

    public function mount(): void
    {
        Gate::authorize('admin');
    }

    public function approve(int $id): void
    {
        Gate::authorize('admin');

        $gift = Contribution::query()->pending()->with('memorial')->find($id);
        if ($gift === null) {
            return;
        }

        $year = $this->typedYear($gift);

        DB::transaction(function () use ($gift, $year): void {
            $decided = Contribution::query()->pending()->whereKey($gift->id)->update([
                'status' => ContributionStatus::Approved,
                'decided_by' => Auth::id(),
                'decided_at' => now(),
            ]);

            if ($decided === 1 && $year !== null && $gift->memorial !== null) {
                $gift->memorial->update(['funded_until' => $year]);
            }
        });

        unset($this->fundedUntil[$id]);
    }

    public function decline(int $id): void
    {
        Gate::authorize('admin');

        Contribution::query()->pending()->whereKey($id)->update([
            'status' => ContributionStatus::Declined,
            'decided_by' => Auth::id(),
            'decided_at' => now(),
        ]);

        unset($this->fundedUntil[$id]);
    }

    public function render(): View
    {
        $pending = Contribution::query()->pending()->with('memorial')->oldest('id')->get();
        foreach ($pending as $gift) {
            if ($gift->memorial !== null && ! array_key_exists($gift->id, $this->fundedUntil)) {
                $this->fundedUntil[$gift->id] = (string) ($gift->memorial->funded_until ?? '');
            }
        }

        return view('livewire.admin.contribution-queue', [
            'pending' => $pending,
            'decided' => Contribution::query()->where('status', '!=', ContributionStatus::Pending)
                ->with('memorial')->latest('decided_at')->latest('id')->limit(self::DECIDED_LIMIT)->get(),
        ]);
    }

    public static function waitingCount(): int
    {
        return Contribution::query()->pending()->count();
    }

    /**
     * The new "funded until" year for a page's gift: null when left empty or unchanged.
     * A year before this one is refused.
     */
    private function typedYear(Contribution $gift): ?int
    {
        if ($gift->memorial === null) {
            return null;
        }

        $typed = Numerals::toWestern(trim($this->fundedUntil[$gift->id] ?? ''));
        if ($typed === '') {
            return null;
        }

        $thisYear = now(config('app.display_timezone'))->year;
        $field = 'fundedUntil.'.$gift->id;
        $this->fundedUntil[$gift->id] = $typed;
        $this->validate(
            [$field => ['integer', 'between:'.$thisYear.','.($thisYear + self::MAX_YEARS_AHEAD)]],
            [$field.'.*' => __('admin.contributions.year_invalid', ['year' => $thisYear])],
        );

        return (int) $typed === $gift->memorial->funded_until ? null : (int) $typed;
    }
}
