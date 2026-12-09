<?php

namespace App\Actions;

use App\Models\OtpCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Check a code once. A code dies when used, after five wrong tries, or when it expires,
 * so six digits cannot be guessed.
 */
class VerifyOtp
{
    public const MAX_ATTEMPTS = 5;

    public function handle(string $phoneE164, string $code): bool
    {
        return DB::transaction(function () use ($phoneE164, $code): bool {
            $otp = OtpCode::query()
                ->where('phone', $phoneE164)
                ->whereNull('consumed_at')->where('expires_at', '>', now())
                ->latest('id')->lockForUpdate()->first();

            if ($otp === null || $otp->attempts >= self::MAX_ATTEMPTS) {
                return false;
            }

            $otp->increment('attempts');

            if (! Hash::check($code, $otp->code_hash)) {
                return false;
            }

            $otp->update(['consumed_at' => now()]);

            return true;
        });
    }
}
