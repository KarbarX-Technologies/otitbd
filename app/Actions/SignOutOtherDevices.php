<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * End every session of this person except the one given, and cycle the "remember me" token,
 * so a lost phone or a shared computer loses access after a password change.
 */
class SignOutOtherDevices
{
    public function handle(User $user, ?string $keepSessionId): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        DB::table((string) config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->when($keepSessionId !== null, fn ($query) => $query->where('id', '!=', $keepSessionId))
            ->delete();
    }
}
