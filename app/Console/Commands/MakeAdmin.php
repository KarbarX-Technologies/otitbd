<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Phone;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The only way to make someone an admin: run on the server, never from the website.
 * A number that has never signed in gets an account now, so the first admin can be set
 * before their first login.
 */
#[Signature('otitbd:admin {phone : Mobile number, e.g. 01712345678} {--revoke : Take admin away}')]
#[Description('Make a phone number an admin, or take admin away')]
class MakeAdmin extends Command
{
    public function handle(): int
    {
        $phone = Phone::toE164((string) $this->argument('phone'));

        if ($phone === null) {
            $this->error('Not a Bangladesh mobile number.');

            return self::FAILURE;
        }

        $revoke = (bool) $this->option('revoke');
        $user = $revoke
            ? User::query()->where('phone', $phone)->first()
            : User::query()->firstOrCreate(['phone' => $phone]);

        if ($user === null) {
            $this->error('No account with that number.');

            return self::FAILURE;
        }

        $user->forceFill(['is_admin' => ! $revoke])->save();
        $this->info(Phone::local($phone).($revoke ? ' is no longer an admin.' : ' is now an admin.'));

        return self::SUCCESS;
    }
}
