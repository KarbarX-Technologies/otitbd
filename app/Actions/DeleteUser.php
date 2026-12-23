<?php

namespace App\Actions;

use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Models\MemorialStory;
use App\Models\MemorialTransfer;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Remove an account. Their memorial pages stay, with no owner, so a family's page never
 * vanishes with one account; an admin can give them a new owner later. They are signed
 * out everywhere at once.
 */
class DeleteUser
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            if (config('session.driver') === 'database') {
                DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }

            if ($user->phone !== null) {
                OtpCode::query()->where('phone', $user->phone)->delete();
            }

            // Their own offers and requests, and offers made to them, go too. A member's request to an
            // admin stays when the owner leaves; past changes of owner stay, without the name.
            MemorialTransfer::query()->where('status', TransferStatus::Pending)
                ->where(fn ($query) => $query->where('to_user_id', $user->id)
                    ->orWhere(fn ($offer) => $offer->where('kind', TransferKind::Owner)->where('from_user_id', $user->id)))
                ->delete();

            // memorials.owner_id is set to null by its foreign key.
            // Their memories stay on the page, signed by nobody.
            MemorialStory::query()->where('user_id', $user->id)->update(['author_name' => null, 'author_relation' => null]);
            $user->delete();
        });
    }
}
