<?php

namespace App\Console\Commands;

use App\Enums\RelativeRequestStatus;
use App\Models\RelativeRequest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Forgets the numbers people asked about after 30 days, as the privacy page promises, and the
 * questions with them. A "no" stays six months, without the number, so that it is respected.
 */
#[Signature('otitbd:forget-relative-requests')]
#[Description('Forget phone numbers and questions sent to relatives after their time')]
class ForgetRelativeRequests extends Command
{
    public function handle(): int
    {
        $old = fn () => RelativeRequest::query()->where('created_at', '<=', now()->subDays(RelativeRequest::DAYS));
        $gone = $old()->whereIn('status', [RelativeRequestStatus::Sent, RelativeRequestStatus::Waiting, RelativeRequestStatus::Ended])->delete();
        $gone += $old()->where('status', RelativeRequestStatus::Declined)->where('answered_at', '<=', now()->subMonths(RelativeRequest::MONTHS_AFTER_NO))->delete();
        $gone += $old()->where('status', RelativeRequestStatus::Agreed)->whereNull('asked_id')->delete();
        $old()->whereNotNull('phone')->update(['phone' => null]);

        $this->info("Forgot {$gone} questions.");

        return self::SUCCESS;
    }
}
