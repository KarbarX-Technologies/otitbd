<?php

namespace App\Livewire\Admin;

use App\Enums\ContributionStatus;
use App\Enums\CostCategory;
use App\Models\Contribution;
use App\Models\Cost;
use App\Support\Money;
use App\Support\Numerals;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Reported gifts, which an admin checks against the bKash or bank statement. Approving puts
 * the gift on the public ledger, with the amount corrected to the statement if the giver typed
 * it wrong, and, for a page's gift, may move the page's "funded until" year to the one the
 * admin types. A fee paid to get the money out (such as a bKash cash-out fee) may be typed
 * too; it goes to the ledger as a payment fee. A gift is decided once.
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

    /**
     * The amount in taka for each waiting gift, by gift id: what the giver typed, until corrected.
     *
     * @var array<int|string, string>
     */
    public array $amounts = [];

    /**
     * The fee paid on each waiting gift, in taka, by gift id; empty means none.
     *
     * @var array<int|string, string>
     */
    public array $fees = [];

    public function mount(): void
    {
        Gate::authorize('admin');
    }

    public function approve(int $id): void
    {
        Gate::authorize('admin');

        $this->resetErrorBag();
        $gift = Contribution::query()->pending()->with('memorial')->find($id);
        if ($gift === null) {
            return;
        }

        $paisa = $this->typedAmount($gift);
        $feePaisa = $this->typedFee($gift, $paisa);
        $year = $this->typedYear($gift);

        DB::transaction(function () use ($gift, $paisa, $feePaisa, $year): void {
            $decided = Contribution::query()->pending()->whereKey($gift->id)->update([
                'amount_paisa' => $paisa,
                'status' => ContributionStatus::Approved,
                'decided_by' => Auth::id(),
                'decided_at' => now(),
            ]);

            if ($decided !== 1) {
                return;
            }

            if ($year !== null && $gift->memorial !== null) {
                $gift->memorial->update(['funded_until' => $year]);
            }

            if ($feePaisa > 0) {
                Cost::query()->create([
                    'category' => CostCategory::PaymentFees,
                    'amount_paisa' => $feePaisa,
                    'spent_on' => now(config('app.display_timezone'))->toDateString(),
                    'note' => __('admin.contributions.fee_note', [
                        'method' => __('contribute.'.$gift->method->value, [], 'bn'),
                        'id' => Numerals::localize($gift->id, 'bn'),
                    ], 'bn'),
                ]);
            }
        });

        unset($this->fundedUntil[$id], $this->amounts[$id], $this->fees[$id]);
    }

    public function decline(int $id): void
    {
        Gate::authorize('admin');

        Contribution::query()->pending()->whereKey($id)->update([
            'status' => ContributionStatus::Declined,
            'decided_by' => Auth::id(),
            'decided_at' => now(),
        ]);

        unset($this->fundedUntil[$id], $this->amounts[$id], $this->fees[$id]);
    }

    public function render(): View
    {
        $pending = Contribution::query()->pending()->with('memorial')->oldest('id')->get();
        foreach ($pending as $gift) {
            if (! array_key_exists($gift->id, $this->amounts)) {
                $this->amounts[$gift->id] = str_replace(',', '', Money::taka($gift->amount_paisa));
            }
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

    /** The amount to approve, in paisa: as typed by the admin, at least 1 taka. */
    private function typedAmount(Contribution $gift): int
    {
        $typed = $this->amounts[$gift->id] ?? '';
        $paisa = $typed === '' ? $gift->amount_paisa : Money::toPaisa($typed);

        if ($paisa === null || $paisa < 100) {
            throw ValidationException::withMessages(['amounts.'.$gift->id => __('contribute.amount_invalid')]);
        }

        return $paisa;
    }

    /** The fee to record, in paisa: 0 when none is typed; never more than the gift. */
    private function typedFee(Contribution $gift, int $giftPaisa): int
    {
        $typed = trim($this->fees[$gift->id] ?? '');
        if ($typed === '') {
            return 0;
        }

        $paisa = Money::toPaisa($typed);
        if ($paisa === null || $paisa > $giftPaisa) {
            throw ValidationException::withMessages(['fees.'.$gift->id => __('admin.contributions.fee_invalid')]);
        }

        return $paisa;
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
