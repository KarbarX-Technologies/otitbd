<?php

namespace App\Models;

use App\Actions\VerifyOtp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * A one-time sign-in code sent by SMS. Only its hash is stored (plus, on a developer's own
 * machine, an encrypted copy for the admin log); rows are pruned after a day.
 *
 * @property int $id
 * @property string $phone
 * @property string $code_hash
 * @property int $attempts
 * @property Carbon $expires_at
 * @property Carbon|null $consumed_at
 * @property string|null $ip
 * @property string|null $code_encrypted only on a developer's machine, never on the live site
 * @property Carbon|null $created_at
 */
class OtpCode extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $hidden = ['code_hash', 'code_encrypted'];

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDay());
    }

    /** @return 'used'|'locked'|'expired'|'waiting' used also covers a code replaced by a newer one */
    public function status(): string
    {
        return match (true) {
            $this->consumed_at !== null => 'used',
            $this->attempts >= VerifyOtp::MAX_ATTEMPTS => 'locked',
            $this->expires_at->isPast() => 'expired',
            default => 'waiting',
        };
    }

    /** The code itself, only on a developer's machine; null on the live site. */
    public function readableCode(): ?string
    {
        return app()->isLocal() && $this->code_encrypted !== null ? Crypt::decryptString($this->code_encrypted) : null;
    }

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }
}
