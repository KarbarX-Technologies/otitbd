<?php

namespace App\Jobs;

use App\Enums\RelativeRequestStatus;
use App\Models\RelativeRequest;
use App\Models\User;
use App\Notifications\RelativeAsks;
use App\Support\RelativeSearch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Puts a question before the person whose number it is, if they may be asked. When they may not,
 * nothing changes and nobody is told.
 */
class DeliverRelativeRequest implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $requestId) {}

    public function handle(): void
    {
        $request = RelativeRequest::query()->with('asker')->find($this->requestId);
        if ($request === null || $request->status !== RelativeRequestStatus::Sent || $request->phone === null) {
            return;
        }

        $asked = User::query()->where('phone', $request->phone)->whereNotNull('phone_verified_at')->first();
        if ($asked === null || ! $this->mayAsk($request, $asked)) {
            return;
        }

        // Taken back meanwhile, or delivered by another try: then this changes no row.
        $delivered = RelativeRequest::query()->whereKey($request->id)->where('status', RelativeRequestStatus::Sent)
            ->update(['asked_id' => $asked->id, 'status' => RelativeRequestStatus::Waiting]);
        if ($delivered === 1 && $asked->email !== null && $asked->email_verified_at !== null) {
            $asked->notify(new RelativeAsks);
        }
    }

    private function mayAsk(RelativeRequest $request, User $asked): bool
    {
        $asker = $request->asker;

        return $asked->id !== $asker->id && $asked->phone_asks_off_at === null
            && $asker->whyNotAsk() === null && $asked->whyNotAsk() === null
            // Once a month at most, not for six after a no, and not when they have agreed.
            && RelativeRequest::query()->where('asker_id', $asker->id)->where('asked_id', $asked->id)
                ->where(fn ($earlier) => $earlier->where('created_at', '>', now()->subDays(RelativeRequest::DAYS))
                    ->orWhere(fn ($no) => $no->where('status', RelativeRequestStatus::Declined)->where('answered_at', '>', now()->subMonths(RelativeRequest::MONTHS_AFTER_NO))))
                ->doesntExist()
            && RelativeRequest::query()->agreedWith($asker)->where(fn ($pair) => $pair->where('asker_id', $asked->id)->orWhere('asked_id', $asked->id))->doesntExist()
            && (new RelativeSearch($asker))->reaches($asked) && (new RelativeSearch($asked))->reaches($asker);
    }
}
