<?php

namespace App\Models;

use App\Enums\Audience;
use App\Enums\DatePrecision;
use App\Enums\FundingStage;
use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Enums\MemberStatus;
use App\Enums\NotableField;
use App\Enums\Visibility;
use App\Jobs\RenameMemorialMedia;
use App\Support\NotableSection;
use App\Support\Search\SoundKey;
use Database\Factories\MemorialFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A memorial page for someone who has passed away. With a notable_field it is a বরেণ্য page,
 * entered by admins, public only while the বরেণ্য switch is on.
 *
 * @property int $id
 * @property string $slug
 * @property int|null $owner_id
 * @property int|null $subject_user_id
 * @property string $name_bn
 * @property string|null $name_en
 * @property Carbon|null $birth_date
 * @property DatePrecision|null $birth_precision
 * @property int|null $birth_year
 * @property Carbon|null $death_date
 * @property DatePrecision|null $death_precision
 * @property int|null $death_year
 * @property int|null $district_id
 * @property int|null $upazila_id
 * @property int|null $union_id
 * @property string|null $village
 * @property string|null $story
 * @property list<string>|null $notable_groups
 * @property list<array{slug: string, relation: string}>|null $notable_links
 * @property int|null $funded_until
 * @property FundingStage|null $funding_told the last email about it
 * @property Visibility $visibility
 * @property bool $show_on_anniversary
 * @property NotableField|null $notable_field
 * @property list<array{title: string, url: string}>|null $sources
 * @property string $link_token
 * @property bool $is_living
 * @property Carbon|null $living_consent_at
 * @property-read string $name
 */
#[Unguarded]
#[Hidden(['link_token', 'name_words', 'name_sounds', 'village_words', 'village_sounds'])]
class Memorial extends Model
{
    /** @use HasFactory<MemorialFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['show_on_anniversary' => false];

    protected static function booted(): void
    {
        static::creating(function (Memorial $memorial): void {
            $memorial->slug ??= Str::lower((string) Str::ulid());
            $memorial->link_token ??= Str::random(40);
        });

        static::saving(function (Memorial $memorial): void {
            [$memorial->name_words, $memorial->name_sounds] = self::searchText($memorial->name_bn.' '.$memorial->name_en);
            [$memorial->village_words, $memorial->village_sounds] = self::searchText((string) $memorial->village);
            // A new year was paid for: the family is told again when that one ends.
            if ($memorial->isDirty('funded_until')) {
                $memorial->funding_told = null;
            }
        });

        // Leaving public view: rename the files so links saved while it was public stop working.
        static::updated(function (Memorial $memorial): void {
            if ($memorial->wasPubliclyListed() && ! $memorial->isPubliclyListed()) {
                RenameMemorialMedia::dispatch($memorial->id);
            }
            // The tree must agree on who is living, also once the page is gone.
            if ($memorial->wasChanged('is_living')) {
                Person::query()->where('memorial_id', $memorial->id)->update(['is_living' => $memorial->is_living, ...($memorial->is_living ? [] : ['phone' => null])]);
            }
        });

        // The database removes the rows with the page; their files must go too.
        static::deleting(function (Memorial $memorial): void {
            $memorial->media()->each(fn (Media $media) => $media->delete());
            PersonPhoto::query()->whereIn('person_id', $memorial->people()->select('id'))->each(fn (PersonPhoto $photo) => $photo->delete());
            // The copy in the family's tree of the photo this page was started with.
            if (! $memorial->is_living && $memorial->owner_id !== null) {
                PersonPhoto::query()->where('uploaded_by', $memorial->owner_id)->whereRelation('person', 'memorial_id', $memorial->id)
                    ->each(fn (PersonPhoto $photo) => $photo->delete());
            }
            // The names added from it go too (foreign key), except people with a page of their own.
            $kept = fn () => $memorial->people()->whereNotNull('memorial_id')->where('memorial_id', '!=', $memorial->id);
            PersonMergeRequest::query()->touching($kept()->pluck('id')->all())->delete();
            $kept()->update(['home_memorial_id' => DB::raw('memorial_id'), 'phone' => null]);
        });
    }

    /**
     * Pages anyone may find: public, never a living person without their consent, and no
     * বরেণ্য page while that switch is off. Search, "আজ স্মরণে" and sitemaps start here.
     *
     * @param  Builder<Memorial>  $query
     * @return Builder<Memorial>
     */
    public function scopePubliclyListed(Builder $query): Builder
    {
        return $query->where('visibility', Visibility::Public)
            ->where(fn (Builder $query) => $query->where('is_living', false)->orWhereNotNull('living_consent_at'))
            ->when(! NotableSection::enabled(), fn (Builder $query) => $query->whereNull('notable_field'));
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

    /** May anyone find and open this page? The same rule as scopePubliclyListed(). */
    public function isPubliclyListed(): bool
    {
        return $this->visibility === Visibility::Public && (! $this->is_living || $this->living_consent_at !== null)
            && ($this->notable_field === null || NotableSection::enabled());
    }

    /** The same rule, for the values before the change being saved. */
    private function wasPubliclyListed(): bool
    {
        return $this->getOriginal('visibility') === Visibility::Public
            && (! $this->getOriginal('is_living') || $this->getOriginal('living_consent_at') !== null)
            && ($this->getOriginal('notable_field') === null || NotableSection::enabled());
    }

    /**
     * What a person card shows.
     *
     * @param  'birth'|'death'|null  $anniversary
     * @return array{slug: string, name: string, village: ?string, district: ?string, born: ?int, died: ?int, age: ?string, anniversary: ?string, photo: ?string}
     */
    public function card(?string $anniversary = null): array
    {
        $lifespan = $this->lifespan();

        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'village' => $this->village,
            'district' => $this->district?->name,
            'born' => $this->birth_year,
            'died' => $this->death_year,
            'age' => $lifespan ? __($lifespan['approx'] ? 'site.age_about' : 'site.age', ['years' => $lifespan['years']]) : null,
            'anniversary' => $anniversary,
            'photo' => $this->portrait?->thumbUrl(),
        ];
    }

    /**
     * How many years the person lived: exact when both dates are known to the day, otherwise the
     * difference of the years, marked approximate. Null without both dates.
     *
     * @return array{years: int, approx: bool}|null
     */
    public function lifespan(): ?array
    {
        if ($this->birth_date === null || $this->death_date === null || $this->death_date->lt($this->birth_date)) {
            return null;
        }

        $exact = $this->birth_precision === DatePrecision::Day && $this->death_precision === DatePrecision::Day;

        return [
            'years' => $exact ? (int) $this->birth_date->diffInYears($this->death_date) : $this->death_date->year - $this->birth_date->year,
            'approx' => ! $exact,
        ];
    }

    /**
     * The other বরেণ্য pages this one belongs with: each of its groups with the group's other
     * members, and its named relations. Only pages the public may see.
     *
     * @return array{groups: array<string, Collection<int, Memorial>>, links: list<array{relation: string, memorial: Memorial}>}
     */
    public function notableCircle(): array
    {
        $groups = [];
        foreach ($this->notable_groups ?? [] as $group) {
            $members = self::query()->publiclyListed()
                ->whereJsonContains('notable_groups', $group)
                ->whereKeyNot($this->getKey())
                ->orderBy('death_date')->orderBy('name_bn')
                ->get();
            if ($members->isNotEmpty()) {
                $groups[$group] = $members;
            }
        }

        $links = $this->notable_links ?? [];
        $pages = $links === [] ? collect() : self::query()->publiclyListed()
            ->whereIn('slug', array_column($links, 'slug'))->get()->keyBy('slug');

        return [
            'groups' => $groups,
            'links' => collect($links)
                ->filter(fn (array $link): bool => $pages->has($link['slug']))
                ->map(fn (array $link): array => ['relation' => $link['relation'], 'memorial' => $pages[$link['slug']]])
                ->values()->all(),
        ];
    }

    /** Is its funding running short, or has it run out? */
    public function fundingStage(): ?FundingStage
    {
        return FundingStage::of($this->funded_until);
    }

    /** Pages are addressed by their slug: /m/{slug}. */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * The person who looks after this page; null when nobody does.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * The account holder this page is about, when they prepared it themselves.
     *
     * @return BelongsTo<User, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    /**
     * A page someone is preparing about themselves while alive. It stays family-only (seen by
     * the owner alone): sharing it while alive is not decided yet. Its family tree may have
     * members (isTreeFamily), who cannot open the page.
     */
    public function isOwnPageWhileAlive(): bool
    {
        return $this->subject_user_id !== null && $this->is_living;
    }

    /**
     * The heirs named on a person's own page, oldest first. Their numbers are for the owner only.
     *
     * @return HasMany<MemorialHeir, $this>
     */
    public function heirs(): HasMany
    {
        return $this->hasMany(MemorialHeir::class)->orderBy('id');
    }

    /**
     * Relatives who joined or asked to, oldest first. The owner is not among them.
     *
     * @return HasMany<MemorialMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(MemorialMember::class)->orderBy('id');
    }

    /**
     * Everyone added to the family tree from this page.
     *
     * @return HasMany<Person, $this>
     */
    public function people(): HasMany
    {
        return $this->hasMany(Person::class, 'home_memorial_id');
    }

    /**
     * Private guest lists, each picked from this page's tree and seen only by its maker.
     *
     * @return HasMany<Occasion, $this>
     */
    public function occasions(): HasMany
    {
        return $this->hasMany(Occasion::class);
    }

    /**
     * Pages whose tree this person is family of. The same rule as isTreeFamily().
     *
     * @param  Builder<Memorial>  $query
     * @return Builder<Memorial>
     */
    public function scopeTreeFamilyOf(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $either) => $either->where('owner_id', $user->id)
            ->orWhere(fn (Builder $joined) => $joined->whereNull('notable_field')
                ->whereHas('members', fn (Builder $member) => $member->where('status', MemberStatus::Active)->where('user_id', $user->id))));
    }

    /** Has this person joined, on a page that can have members? */
    public function hasActiveMember(User $user): bool
    {
        return ! $this->isOwnPageWhileAlive() && $this->isTreeMember($user);
    }

    /** Has this person joined the family tree? On an own page while alive that opens only the tree. */
    public function isTreeMember(User $user): bool
    {
        return $this->notable_field === null && $this->members()->active()->where('user_id', $user->id)->exists();
    }

    /**
     * Offers, requests and past changes of owner, newest first.
     *
     * @return HasMany<MemorialTransfer, $this>
     */
    public function transfers(): HasMany
    {
        return $this->hasMany(MemorialTransfer::class)->latest('id');
    }

    /** The page's family: its owner and the relatives who joined. */
    public function isFamily(?User $user): bool
    {
        return $user !== null && ($this->owner_id === $user->id || $this->hasActiveMember($user));
    }

    /** The tree's family: the page's, and those invited to the tree of an own page while its person is alive. */
    public function isTreeFamily(?User $user): bool
    {
        return $user !== null && ($this->owner_id === $user->id || $this->isTreeMember($user));
    }

    /**
     * What the family calls each person who looks after or has joined the page, by account.
     *
     * @return array<int, string>
     */
    public function familyNames(): array
    {
        $names = $this->members()->get()->mapWithKeys(fn (MemorialMember $member): array => [$member->user_id => $member->label()])->all();
        if ($this->owner !== null) {
            $names[$this->owner->id] = filled($this->owner->name) ? (string) $this->owner->name : (string) __('family.someone');
        }

        return $names;
    }

    /** May relatives join and add to it? Not an own page while alive, a বরেণ্য page or one with no owner. */
    public function takesMembers(): bool
    {
        return $this->owner_id !== null && $this->notable_field === null && ! $this->isOwnPageWhileAlive();
    }

    /** May relatives be invited to its tree? Also on an own page while alive; the page stays closed to them. */
    public function takesTreeMembers(): bool
    {
        return $this->takesMembers() || ($this->owner_id !== null && $this->isOwnPageWhileAlive() && config('features.family_tree'));
    }

    /**
     * Reports that the person of this own page has died, newest first.
     *
     * @return HasMany<DeathReport, $this>
     */
    public function deathReports(): HasMany
    {
        return $this->hasMany(DeathReport::class)->latest('id');
    }

    /**
     * Own pages, while alive, whose death this person may report: they own it, or it names
     * their confirmed phone as an heir. Kept in step with MemorialPolicy::reportDeath.
     *
     * @param  Builder<Memorial>  $query
     * @return Builder<Memorial>
     */
    public function scopeReportableBy(Builder $query, User $user): Builder
    {
        $phone = $user->phone_verified_at !== null ? $user->phone : null;

        return $query->whereNotNull('subject_user_id')->where('is_living', true)
            ->where(fn (Builder $who) => $who->where('owner_id', $user->id)
                ->when($phone !== null, fn (Builder $q) => $q->orWhereHas('heirs', fn (Builder $heir) => $heir->where('phone', $phone))));
    }

    /**
     * The page's photos and videos, in the owner's order.
     *
     * @return HasMany<Media, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(Media::class)->orderBy('position')->orderBy('id');
    }

    /**
     * The family's own memories, oldest first; show only visibleTo() ones.
     *
     * @return HasMany<MemorialStory, $this>
     */
    public function stories(): HasMany
    {
        return $this->hasMany(MemorialStory::class)->orderBy('id');
    }

    /**
     * Visitors' messages, newest first; only approved() ones may be shown.
     *
     * @return HasMany<MemorialMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(MemorialMessage::class)->latest('id');
    }

    /**
     * The portrait: the first ready photo everyone may see, in the owner's order; null shows the placeholder.
     *
     * @return HasOne<Media, $this>
     */
    public function portrait(): HasOne
    {
        return $this->hasOne(Media::class)->ofMany(['position' => 'min', 'id' => 'min'], fn (Builder $query) => $query
            ->where('kind', MediaKind::Photo)->where('status', MediaStatus::Ready)->where('audience', Audience::Everyone));
    }

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /** @return BelongsTo<Upazila, $this> */
    public function upazila(): BelongsTo
    {
        return $this->belongsTo(Upazila::class);
    }

    /** @return BelongsTo<Union, $this> */
    public function union(): BelongsTo
    {
        return $this->belongsTo(Union::class);
    }

    /**
     * A text's words and their bare sounds, each list wrapped in spaces so a search can ask
     * for a word that begins with what was typed (" krim").
     *
     * @return array{0: string, 1: string}
     */
    public static function searchText(string $text): array
    {
        $words = array_values(array_unique(array_filter(SoundKey::words($text), fn (string $w): bool => ! ctype_digit($w))));
        $sounds = array_values(array_unique(array_filter(array_map(SoundKey::bare(...), $words), fn (string $s): bool => strlen($s) >= 2)));

        return [' '.implode(' ', $words).' ', ' '.implode(' ', $sounds).' '];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'birth_precision' => DatePrecision::class,
            'death_date' => 'date',
            'death_precision' => DatePrecision::class,
            'visibility' => Visibility::class,
            'show_on_anniversary' => 'boolean',
            'notable_field' => NotableField::class,
            'sources' => 'array',
            'notable_groups' => 'array',
            'notable_links' => 'array',
            'is_living' => 'boolean',
            'living_consent_at' => 'datetime',
            'funded_until' => 'integer',
            'funding_told' => FundingStage::class,
        ];
    }
}
