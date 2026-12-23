<?php

namespace App\Actions;

use App\Enums\TransferKind;
use App\Models\Memorial;
use App\Models\MemorialTransfer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The chosen person takes over a page. False when the offer is not theirs, has ended, or
 * the page has changed hands since it was made.
 */
class AcceptPageOffer
{
    public function __construct(private TransferMemorial $transfer) {}

    public function handle(MemorialTransfer $offer, User $user): bool
    {
        return DB::transaction(function () use ($offer, $user): bool {
            // The page first, always: two acceptances at once wait for each other here.
            $memorial = Memorial::query()->lockForUpdate()->find($offer->memorial_id);
            $offer = MemorialTransfer::query()->live()->where('kind', TransferKind::Owner)->lockForUpdate()->find($offer->id);

            if ($memorial === null || $offer === null || ! $offer->isFor($user)
                || ! $memorial->takesMembers() || $memorial->owner_id !== $offer->from_user_id) {
                return false;
            }

            return $this->transfer->handle($memorial, $user, TransferKind::Owner, $user, asked: $offer);
        });
    }
}
