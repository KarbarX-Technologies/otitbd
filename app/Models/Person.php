<?php

namespace App\Models;

use App\Enums\DatePrecision;
use App\Enums\Gender;
use App\Enums\LinkType;
use App\Enums\MediaStatus;
use App\Enums\Relation;
use App\Enums\Visibility;
use App\Support\Age;
use Database\Factories\PersonFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * Someone in a family tree, living or passed away, often only a name. The family of the page
 * they were added from (the home page) looks after the entry.
 *
 * @property int $id
 * @property string $slug
 * @property int $home_memorial_id
 * @property int|null $added_by
 * @property int|null $memorial_id
 * @property int|null $user_id
 * @property string $name_bn
 * @property string|null $name_en
 * @property Gender|null $gender
 * @property bool $is_living
 * @property int|null $birth_year
 * @property bool $birth_about
 * @property int|null $death_year
 * @property bool $death_about
 * @property string|null $phone read it through FamilyTree::phoneOf(), which knows who may see it
 * @property-read PersonPhoto|null $photo read it through FamilyTree::photoOf(), which knows who may see it
 * @property-read string $name
 * @property-read DatePrecision $birth_precision
 * @property-read DatePrecision $death_precision
 */
#[Hidden(['phone'])]
#[Unguarded]
class Person extends Model
{
    /** @use HasFactory<PersonFactory> */
    use HasFactory;

    /** People one page may hold. */
    public const MAX_PER_PAGE = 500;

    /** @var array<string, mixed> */
    protected $attributes = ['birth_about' => false, 'death_about' => false];

    protected static function booted(): void
    {
        static::creating(function (Person $person): void {
            $person->slug ??= Str::lower((string) Str::ulid());
        });

        // A number is for the living, and for the family it was given to.
        static::saving(function (Person $person): void {
            if (! $person->is_living || ($person->exists && $person->isDirty('home_memorial_id'))) {
                $person->phone = null;
            }
        });

        // Taken out of a page's tree: what that page's owner agreed to about them ends.
        static::updated(function (Person $person): void {
            if ($person->wasChanged('home_memorial_id')) {
                PersonMergeRequest::query()->touching([$person->id])->delete();
                $person->photos->each(fn (PersonPhoto $photo) => $photo->delete());
            }
        });

        // The database removes the rows; their files must go too.
        static::deleting(function (Person $person): void {
            $person->photos->each(fn (PersonPhoto $photo) => $photo->delete());
        });
    }

    /** The entry of the person a page is about, made the first time the tree needs it. */
    public static function ofPage(Memorial $memorial): self
    {
        return self::query()->firstOrCreate(['memorial_id' => $memorial->id], [
            'home_memorial_id' => $memorial->id,
            'user_id' => $memorial->subject_user_id,
            'name_bn' => $memorial->name_bn,
            'name_en' => $memorial->name_en,
            'is_living' => $memorial->is_living,
            'birth_year' => $memorial->birth_date?->year,
            'birth_about' => $memorial->birth_precision === DatePrecision::About,
            'death_year' => $memorial->death_date?->year,
            'death_about' => $memorial->death_precision === DatePrecision::About,
        ]);
    }

    /** Start the page of someone who has died and has only a name: family-only, looked after by this user. */
    public function startPage(User $owner): Memorial
    {
        $page = Memorial::query()->create([
            'owner_id' => $owner->id,
            'name_bn' => $this->name_bn,
            'name_en' => $this->name_en,
            'birth_date' => $this->birth_year === null ? null : $this->birth_year.'-01-01',
            'birth_precision' => $this->birth_year === null ? null : $this->birth_precision,
            'death_date' => $this->death_year === null ? null : $this->death_year.'-01-01',
            'death_precision' => $this->death_year === null ? null : $this->death_precision,
            'visibility' => Visibility::Family,
        ]);
        $this->update(['memorial_id' => $page->id]);

        return $page;
    }

    /** Mark this entry as someone's own, unless it is taken or they are in this page's tree already. */
    public function claimFor(User $user): void
    {
        self::query()->whereKey($this->id)->whereNull('user_id')->where('is_living', true)->whereNull('memorial_id')
            ->whereNotExists(fn ($taken) => $taken->from('people as other')
                ->where('other.home_memorial_id', $this->home_memorial_id)->where('other.user_id', $user->id))
            ->update(['user_id' => $user->id]);
        $this->refresh();
    }

    /**
     * A wife is a woman and a husband a man, so what is known of one says it of the other too, also
     * after a correction. In another page's tree it fills only what is empty.
     *
     * @param  list<int>  $told  people already done
     */
    public function tellSpouses(array $told = []): void
    {
        if ($this->gender === null) {
            return;
        }
        $told[] = $this->id;
        $links = FamilyLink::query()->where('type', LinkType::SpouseOf)->touching([$this->id])->get();
        $spouses = self::query()->whereKeyNot($told)
            ->whereKey([...$links->pluck('from_person_id'), ...$links->pluck('to_person_id')])
            ->where(fn ($query) => $query->whereNull('gender')
                ->orWhere(fn ($wrong) => $wrong->where('gender', $this->gender)->where('home_memorial_id', $this->home_memorial_id)))
            ->get();
        foreach ($spouses as $spouse) {
            $spouse->update(['gender' => $this->gender->other()]);
            $spouse->tellSpouses($told);
        }
    }

    /**
     * How the form asks who someone is: by the family's own words, never "man or woman".
     *
     * @return array{male: Relation, female: Relation}
     */
    public function familyWords(): array
    {
        $links = FamilyLink::query()->touching([$this->id])->get();

        return match (true) {
            $links->contains('type', LinkType::SpouseOf) => ['male' => Relation::Husband, 'female' => Relation::Wife],
            $links->contains('from_person_id', $this->id) => ['male' => Relation::Father, 'female' => Relation::Mother],
            default => ['male' => Relation::Son, 'female' => Relation::Daughter],
        };
    }

    /** Are they the person their home page is about? */
    public function isRoot(): bool
    {
        return $this->memorial_id !== null && $this->memorial_id === $this->home_memorial_id;
    }

    /** A number is kept and shown only for someone living who is surely 18; their own page knows best. */
    public function mayHavePhone(): bool
    {
        return $this->isAlive() && Age::isAdult($this->memorial ?? $this);
    }

    /** Name and years to show another family: their page knows best, when its owner looks after the entry too. */
    public function facts(): self|Memorial
    {
        return $this->memorial !== null && $this->memorial->owner_id === $this->home->owner_id ? $this->memorial : $this;
    }

    public function isAlive(): bool
    {
        return $this->is_living && ($this->memorial === null || $this->memorial->is_living);
    }

    /**
     * The pages this person belongs to: where they were added, and their own.
     *
     * @return list<int>
     */
    public function pageIds(): array
    {
        return array_values(array_unique(array_filter([$this->home_memorial_id, $this->memorial_id])));
    }

    /**
     * The year they were born and whether it is only "about"; their page knows best.
     *
     * @return array{0: int|null, 1: bool}
     */
    public function bornIn(): array
    {
        return $this->memorial !== null
            ? [$this->memorial->birth_year, $this->memorial->birth_precision === DatePrecision::About]
            : [$this->birth_year, $this->birth_about];
    }

    /**
     * The name in the visitor's language; Bangla when there is no English name.
     *
     * @return Attribute<string, never>
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn (): string => app()->getLocale() === 'en' && filled($this->name_en) ? $this->name_en : $this->name_bn);
    }

    /**
     * So <x-life-years> can show an entry as it shows a page.
     *
     * @return Attribute<DatePrecision, never>
     */
    protected function birthPrecision(): Attribute
    {
        return Attribute::get(fn (): DatePrecision => self::precision($this->birth_about));
    }

    /** @return Attribute<DatePrecision, never> */
    protected function deathPrecision(): Attribute
    {
        return Attribute::get(fn (): DatePrecision => self::precision($this->death_about));
    }

    private static function precision(bool $about): DatePrecision
    {
        return $about ? DatePrecision::About : DatePrecision::Year;
    }

    /** @return HasMany<PersonPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(PersonPhoto::class);
    }

    /**
     * The one that is shown: the newest that is ready.
     *
     * @return HasOne<PersonPhoto, $this>
     */
    public function photo(): HasOne
    {
        return $this->hasOne(PersonPhoto::class)->ofMany(['id' => 'max'], fn ($query) => $query->where('status', MediaStatus::Ready));
    }

    /** @return BelongsTo<Memorial, $this> */
    public function home(): BelongsTo
    {
        return $this->belongsTo(Memorial::class, 'home_memorial_id');
    }

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'is_living' => 'boolean',
            'birth_about' => 'boolean',
            'death_about' => 'boolean',
            'phone' => 'encrypted',
        ];
    }
}
