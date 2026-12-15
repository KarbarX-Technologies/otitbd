<?php

namespace App\Http\Controllers;

use App\Enums\CostCategory;
use App\Models\Contribution;
use App\Models\Cost;
use App\Models\Memorial;
use App\Models\SmsMessage;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * The public cost ledger: every bill, the totals, and what one memorial page costs this year.
 * SMS costs come from the SMS log; every other cost is entered by an admin. Gifts appear once
 * an admin approves them, never with the sender's number or transaction id.
 */
class LedgerController extends Controller
{
    /** Row order on the page; 'sms' is the SMS log, the rest are CostCategory values. */
    private const ROWS = ['storage', 'server', 'domain', 'sms', 'payment_fees', 'other'];

    public function __invoke(): View
    {
        $yearStart = now(config('app.display_timezone'))->startOfYear();

        $thisYear = $this->byCategory($yearStart);
        $allTime = $this->byCategory(null);
        $yearTotal = array_sum($thisYear);
        $memorialCount = Memorial::query()->count();
        $receivedAll = (int) Contribution::query()->approved()->sum('amount_paisa');

        return view('ledger', [
            'year' => $yearStart->year,
            'rows' => array_map(fn (string $key): array => ['key' => $key, 'year' => $thisYear[$key], 'all' => $allTime[$key]], self::ROWS),
            'yearTotalPaisa' => $yearTotal,
            'allTimeTotalPaisa' => array_sum($allTime),
            'memorialCount' => $memorialCount,
            'costPerMemorialPaisa' => $memorialCount > 0 ? intdiv($yearTotal + intdiv($memorialCount, 2), $memorialCount) : null,
            'costs' => Cost::query()->latest('spent_on')->latest('id')->simplePaginate(50),
            'receivedYearPaisa' => (int) Contribution::query()->approved()->where('decided_at', '>=', $yearStart->copy()->utc())->sum('amount_paisa'),
            'receivedAllPaisa' => $receivedAll,
            'balancePaisa' => $receivedAll - array_sum($allTime),
            'gifts' => Contribution::query()->approved()->with('memorial')->latest('decided_at')->latest('id')->simplePaginate(50, pageName: 'gifts'),
        ]);
    }

    /**
     * Paisa spent per row since a date (null: ever).
     *
     * @return array<string, int>
     */
    private function byCategory(?Carbon $since): array
    {
        $totals = array_fill_keys(self::ROWS, 0);

        Cost::query()
            ->when($since, fn ($query) => $query->where('spent_on', '>=', $since->toDateString()))
            ->selectRaw('category, sum(amount_paisa) as total')
            ->groupBy('category')
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$totals): void {
                $totals[CostCategory::from($row->category)->value] = (int) $row->total;
            });

        $totals['sms'] = (int) SmsMessage::query()
            ->when($since, fn ($query) => $query->where('created_at', '>=', $since->copy()->utc()))
            ->sum('cost_paisa');

        return $totals;
    }
}
