<?php

namespace App\Models;

use App\Enums\KinWords;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\ResetPasswordLink;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

#[Fillable(['name', 'phone', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
/**
 * Someone who signs in with their phone (E.164) and an SMS code, or with a password and
 * their phone or confirmed email (stored lower-case).
 *
 * @property int $id
 * @property string|null $phone
 * @property Carbon|null $phone_verified_at
 * @property string|null $email
 * @property Carbon|null $email_verified_at
 * @property string|null $password
 * @property string|null $name
 * @property bool $is_admin
 * @property KinWords|null $kin_words
 * @property Carbon|null $created_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, Prunable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'kin_words' => KinWords::class,
        ];
    }

    /**
     * Email accounts whose confirmation link was never clicked, a day on: they could never
     * sign in, and keeping them would hold the address.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->whereNull('phone')
            ->whereNull('email_verified_at')
            ->where('created_at', '<', now()->subDay());
    }

    /**
     * The "forgot password" email, in the visitor's language and through the queue.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify((new ResetPasswordLink($token))->locale(app()->getLocale()));
    }

    /**
     * Memorial pages this person looks after.
     *
     * @return HasMany<Memorial, $this>
     */
    public function memorials(): HasMany
    {
        return $this->hasMany(Memorial::class, 'owner_id');
    }

    /**
     * Private guest lists this person made.
     *
     * @return HasMany<Occasion, $this>
     */
    public function occasions(): HasMany
    {
        return $this->hasMany(Occasion::class);
    }

    /**
     * The page this person is preparing about themselves while alive, if any.
     *
     * @return HasOne<Memorial, $this>
     */
    public function ownPage(): HasOne
    {
        return $this->hasOne(Memorial::class, 'subject_user_id');
    }
}
