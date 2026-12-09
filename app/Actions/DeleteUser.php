<?php

namespace App\Actions;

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

            // memorials.owner_id is set to null by its foreign key.
            $user->delete();
        });
    }
}
