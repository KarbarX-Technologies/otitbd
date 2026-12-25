<?php

namespace App\Console\Commands;

use App\Models\Memorial;
use App\Notifications\FundingRunsOut;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Emails the owner of a page once when its funding is running short and once when the general
 * fund takes over. An owner without a confirmed email reads the same on "আমার পাতা"; no SMS.
 */
#[Signature('otitbd:tell-funding')]
#[Description('Tell page owners once when funding runs short, and once when it has run out')]
class TellFunding extends Command
{
    public function handle(): int
    {
        $told = 0;

        Memorial::query()
            ->where('funded_until', '<=', now(config('app.display_timezone'))->year)
            ->whereHas('owner', fn ($owner) => $owner->whereNotNull('email')->whereNotNull('email_verified_at'))
            ->with('owner')
            ->eachById(function (Memorial $memorial) use (&$told): void {
                $stage = $memorial->fundingStage();
                if ($stage === null || $memorial->funding_told === $stage) {
                    return;
                }

                // Written down first: a run that breaks may leave an email out, but never sends one twice.
                $memorial->forceFill(['funding_told' => $stage])->saveQuietly();
                $memorial->owner?->notify(new FundingRunsOut($memorial, $stage));
                $told++;
            });

        $this->info("Told {$told} owners.");

        return self::SUCCESS;
    }
}
