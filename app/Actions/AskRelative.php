<?php

namespace App\Actions;

use App\Enums\RelativeRequestStatus;
use App\Jobs\DeliverRelativeRequest;
use App\Models\RelativeRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ask whoever has this number how the two are related. It stores the question and nothing more:
 * whether the number is here is looked at later, by the queue, so that neither the answer nor
 * the time it takes says anything.
 */
class AskRelative
{
    /** @param string $phone E.164 */
    public function handle(User $asker, string $phone): void
    {
        $why = $asker->whyNotAsk() ?? ($phone === $asker->phone ? 'self' : null);
        if ($why !== null) {
            $this->refuse($why);
        }

        $request = DB::transaction(function () use ($asker, $phone): ?RelativeRequest {
            // Two questions sent at once must not both fit under the limit.
            User::query()->whereKey($asker->id)->lockForUpdate()->first();

            if (RelativeRequest::query()->openFor($asker)->get()->contains(fn (RelativeRequest $open): bool => $open->phone === $phone)) {
                return null;
            }
            $sent = RelativeRequest::query()->where('asker_id', $asker->id);
            if ((clone $sent)->where('created_at', '>', now()->subDay())->count() >= RelativeRequest::A_DAY
                || $sent->recent()->count() >= RelativeRequest::A_MONTH) {
                $this->refuse('limit');
            }

            return RelativeRequest::query()->create(['asker_id' => $asker->id, 'phone' => $phone, 'status' => RelativeRequestStatus::Sent]);
        });

        if ($request !== null) {
            DeliverRelativeRequest::dispatch($request->id);
        }
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['phone' => __('find.cannot_ask_'.$why)]);
    }
}
