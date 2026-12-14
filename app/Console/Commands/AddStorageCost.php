<?php

namespace App\Console\Commands;

use App\Enums\CostCategory;
use App\Models\Cost;
use App\Support\Numerals;
use App\Support\Settings;
use App\Support\StorageCost;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Once a month (run daily, so a missed day catches up), add the R2 storage of the month just
 * ended to the public ledger: the GBs stored now past the free ones, at the rate set on the
 * admin panel. Each month is billed once. A month with nothing to pay is marked billed, with
 * no ledger entry.
 */
#[Signature('otitbd:add-storage-cost')]
#[Description('Add last month\'s R2 storage to the cost ledger')]
class AddStorageCost extends Command
{
    private const BILLED = 'storage.last_billed_month';

    public function handle(): int
    {
        $month = now(config('app.display_timezone'))->subMonthNoOverflow();
        $key = $month->format('Y-m');

        if (Settings::get(self::BILLED) === $key) {
            $this->info("{$key} already added.");

            return self::SUCCESS;
        }

        $backups = StorageCost::backupBytes();
        if ($backups === null) {
            $this->error('The backup bucket could not be listed; trying again tomorrow.');

            return self::FAILURE;
        }

        $bytes = StorageCost::mediaBytes() + $backups;
        $paisa = StorageCost::paisaFor($bytes);

        DB::transaction(function () use ($month, $key, $bytes, $paisa): void {
            if ($paisa > 0) {
                Cost::query()->create([
                    'category' => CostCategory::Storage,
                    'amount_paisa' => $paisa,
                    'spent_on' => $month->endOfMonth()->toDateString(),
                    // Only the numbers become Bengali digits ("R2" keeps its 2).
                    'note' => __('admin.storage.ledger_note', [
                        'gb' => Numerals::localize(StorageCost::gb($bytes), 'bn'),
                        'free' => Numerals::localize(StorageCost::freeGb(), 'bn'),
                        'month' => Numerals::localize($month->locale('bn')->translatedFormat('F Y'), 'bn'),
                    ], 'bn'),
                ]);
            }

            Settings::set(self::BILLED, $key);
        });

        $this->info("{$key}: ".StorageCost::gb($bytes)." GB, {$paisa} paisa.");

        return self::SUCCESS;
    }
}
