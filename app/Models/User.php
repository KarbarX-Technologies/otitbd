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
use Illuminate\Support\Collection;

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
 * @property Carbon|null $findable_at since when relatives in joined families may find them by name; empty when they may not
 * @property Carbon|null $phone_asks_off_at since when nobody may ask them by phone number how they are related; empty when relatives may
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
            'findable_at' => 'datetime',
            'phone_asks_off_at' => 'datetime',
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

    /** Why relatives cannot be allowed to find them by name yet: no entry in a tree is theirs, or none says they are surely 18. */
    public function whyNotFindable(): ?string
    {
        $entries = Person::query()->with('memorial')->where('user_id', $this->id)->get()->filter(fn (Person $person): bool => $person->isAlive());

        return $entries->isEmpty() ? 'unclaimed' : ($entries->contains(fn (Person $person): bool => $person->mayHavePhone()) ? null : 'age');
    }

    /** Why they can neither ask a relative by phone number nor be asked: no confirmed number of their own, or as whyNotFindable(). */
    public function whyNotAsk(): ?string
    {
        return $this->phone === null || $this->phone_verified_at === null ? 'phone' : $this->whyNotFindable();
    }

    /** The name a relative they ask is shown: the account's, or else their own entry's in a tree. */
    public function nameForRelatives(): string
    {
        return $this->name ?: (Person::query()->where('user_id', $this->id)->orderBy('id')->first()->name ?? (string) __('family.someone'));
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
     * The guest lists of this user's own that someone is on, newest first. Lists of a family they
     * have left are not among them, and neither is the one being filled now.
     *
     * @return Collection<int, OccasionGuest>
     */
    public function invitationsOf(Person $person, ?Occasion $except = null): Collection
    {
        return OccasionGuest::query()->where('person_id', $person->id)
            ->whereIn('occasion_id', $this->occasions()->whereIn('memorial_id', Memorial::query()->treeFamilyOf($this)->select('id'))->whereKeyNot($except?->id)->select('id'))
            ->with('occasion')->get()
            ->sortByDesc(fn (OccasionGuest $guest): array => [($guest->occasion->held_on ?? $guest->occasion->created_at)?->toDateString(), $guest->occasion_id])
            ->values()->toBase();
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
