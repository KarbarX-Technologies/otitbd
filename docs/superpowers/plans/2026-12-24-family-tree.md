# Family Tree Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A family builds its tree from a memorial page, with as little as a name, and strangers see only what they may.

**Architecture:** `people` holds everyone, `family_links` holds two relations only, `parent_of` and `spouse_of`. `FamilyTree::open($page, $viewer)` is the only way a screen reads them: it loads the tree and drops everyone this viewer may not see, so a hidden person never reaches a view. `Kinship` names people and `TreeLayout` places them, both from that object. `LinkPeople` is the only action that makes a link. The tree screens are plain Blade pages with form posts, so no name sits in Livewire state.

**Tech Stack:** Laravel 13, Blade, Livewire 4 (existing screens only), Tailwind, PostgreSQL 16, Pest, Larastan level 6. No new dependency.

**Spec:** `docs/superpowers/specs/2026-12-23-family-tree-design.md`. **Pictures:** `design/family-tree/`.

The code below was written and run in a throwaway copy on top of `63ff074`. There each task passed its tests and static analysis at its own commit, and the whole suite passed at the end. In a "Change" block, `+` and `-` lines are the change and the rest shows where it goes.

## Global Constraints

- No new Composer or npm package. Never edit a migration that has run. Never run `migrate:fresh` or `db:wipe`.
- `FEATURE_FAMILY_TREE` is off by default. While off, every route here is 404 and the memorial page is unchanged. It goes on for the live site only when the owner says so.
- All text in `lang/bn` and `lang/en`; none in Blade. Bengali numerals through `@digits(...)`.
- A living person is seen only by the family of the page they were added from. Nothing may show that somebody is hidden: no count, no gap, no note.
- A page or entry someone may not open answers 404, never 403.
- Siblings, uncles and grandparents are worked out, never stored.
- At most 500 people a page. A page of 500 opens in under 20 queries.
- No SMS and no email. WhatsApp links are opened by the user.
- No religion is named, asked or stored.
- Scene mood `calm` for the two tree views, `still` for forms. Touch targets at least 44px (`min-h-11`).
- Tests use the file-level helper functions and never `$this->x` (Larastan reads them too). Every sample person is invented.
- After any change of Tailwind classes or CSS: `npm run build`.
- Do not push or merge: a push to `main` deploys the live site.

## Settled while planning (the spec now says the same)

1. **"এটি আমি" is once per page's tree**, not once overall. A cousin may be in his father's side and his mother's.
2. **A name-only person is public only through a page the visitor may open.** Joining a family-only page to a public one does not publish the names on the first.
3. **Adding the second parent has a ticked box, "they were married"**, so the couple is joined unless the family says no.
4. **`memorial_members.asked_side_at`** remembers that the question about the mother's side was asked.
5. **"এটি আমি নই"** takes a claim back, and the owner of either page can part two joined pages.
6. **Only the page's owner may mark someone with an account as passed away**, because that makes the name public.
7. **Removing someone who has a page of their own** keeps the page and what its family added.
8. **A person can start a tree from their own page.** While they live, only they see it.
9. **Merging two families' trees is not here.** It is the next spec. `person_merge_requests` is made now and stays unused.

## File map

| File | Job |
|---|---|
| `app/Models/{Person,FamilyLink}.php` | One per new table |
| `app/Support/FamilyTree.php` | What one viewer may see; the only reader |
| `app/Policies/PersonPolicy.php` | Who may change an entry |
| `app/Actions/{LinkPeople,AddRelative,RemovePerson}.php` | Joining, adding, removing |
| `app/Support/{Kinship,TreeLayout,PersonFacts}.php` | Names, positions, the shared form fields |
| `app/Http/Controllers/{FamilyTreeController,PersonController}.php` | The tree pages; the page of one person |
| `app/Http/Middleware/FamilyTreeOn.php` | 404 while the switch is off |
| `resources/views/tree/*`, `resources/views/components/tree/*` | The screens |
| `lang/{bn,en}/{tree,kinship}.php` | All the words |

---

### Task 1: Tables, models and the switch

**Files:**
- Create: `app/Enums/Gender.php`, `app/Enums/KinWords.php`, `app/Enums/LinkType.php`, `app/Models/FamilyLink.php`, `app/Models/Person.php`, `config/features.php`, `database/factories/PersonFactory.php`, `database/migrations/2026_12_25_090000_create_people_table.php`, `database/migrations/2026_12_25_090001_add_family_tree_fields.php`
- Modify: `app/Models/Memorial.php`, `app/Models/MemorialInvite.php`, `app/Models/MemorialMember.php`, `app/Models/User.php`
- Test: `tests/Feature/PeopleTest.php`, `tests/Pest.php`

**Interfaces:**
- Consumes: `Memorial::members()`, `Memorial::isFamily(?User): bool`, `MemorialInvite::issue()`, test helpers `familyPage()`, `memberOf()` (all exist today).
- Produces: `Person` (`Person::ofPage(Memorial): Person`, `isRoot(): bool`, `pageIds(): list<int>`, `home()`, `memorial()`, `MAX_PER_PAGE = 500`)
- Produces: `FamilyLink` (`from()`, `to()`, `scopeTouching(Builder, array $ids)`)
- Produces: `Memorial::people(): HasMany`, `Memorial::scopeFamilyOf(Builder, User)`
- Produces: `MemorialInvite::issue(Memorial, User, ?Person $as = null): string`
- Produces: `Gender::{Male,Female}`, `LinkType::{ParentOf,SpouseOf}`, `KinWords::{Dada,Thakurda}`; `config('features.family_tree')`
- Produces: test helpers `relativeOn(Memorial, array = []): Person`, `linkUp(LinkType, Person, Person): FamilyLink`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/PeopleTest.php`:

```php
<?php

use App\Actions\DeleteUser;
use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\QueryException;

it('keeps the tree off until it is switched on', function () {
    expect(config('features.family_tree'))->toBeFalse();
});

it('makes one entry for the person of a page, with what the page knows', function () {
    $memorial = familyPage(['name_bn' => 'আব্দুল মালেক']);

    $person = Person::ofPage($memorial);

    expect(Person::ofPage($memorial)->is($person))->toBeTrue()
        ->and($person->isRoot())->toBeTrue()
        ->and($person->name_bn)->toBe('আব্দুল মালেক')
        ->and($person->is_living)->toBeFalse()
        ->and($person->birth_year)->toBe(1948)
        ->and($person->death_year)->toBe(2019);
});

it('never guesses whether someone is living', function () {
    Person::query()->create(['home_memorial_id' => familyPage()->id, 'name_bn' => 'কামাল']);
})->throws(QueryException::class);

it('follows the page when an admin corrects living or passed away', function () {
    $memorial = Memorial::factory()->living()->create();
    $person = Person::ofPage($memorial);

    $memorial->update(['is_living' => false, 'death_date' => '2026-01-01', 'death_precision' => 'year']);

    expect($person->refresh()->is_living)->toBeFalse();
});

it('deletes the names with the page, but keeps a relative who has their own page', function () {
    $memorial = familyPage();
    $root = Person::ofPage($memorial);
    $nameOnly = relativeOn($memorial);
    $theirs = familyPage();
    $withPage = relativeOn($memorial, ['memorial_id' => $theirs->id]);
    linkUp(LinkType::ParentOf, $nameOnly, $root);

    $memorial->delete();

    expect(Person::query()->pluck('id')->all())->toBe([$withPage->id])
        ->and($withPage->refresh()->home_memorial_id)->toBe($theirs->id)
        ->and(FamilyLink::query()->count())->toBe(0);
});

it('keeps the people an account added, and its own entry as a name', function () {
    $memorial = familyPage();
    $member = memberOf($memorial);
    $added = relativeOn($memorial, ['added_by' => $member->id]);
    $self = relativeOn($memorial, ['user_id' => $member->id, 'is_living' => true]);

    app(DeleteUser::class)->handle($member);

    expect($added->refresh()->added_by)->toBeNull()
        ->and($self->refresh()->user_id)->toBeNull()
        ->and($self->is_living)->toBeTrue();
});

it('finds the same family pages in a query as one by one', function () {
    $user = User::factory()->create();
    $owned = familyPage(['owner_id' => $user->id]);
    $joined = familyPage();
    $asked = familyPage();
    $own = Memorial::factory()->familyOnly()->living()->create(['owner_id' => User::factory()->create()->id, 'subject_user_id' => User::factory()->create()->id]);
    foreach ([[$joined, 'active'], [$asked, 'pending'], [$own, 'active']] as [$page, $status]) {
        $page->members()->create(['user_id' => $user->id, 'status' => $status]);
    }

    $ids = Memorial::query()->familyOf($user)->pluck('id')->sort()->values()->all();

    expect($ids)->toBe([$owned->id, $joined->id])
        ->and(Memorial::all()->filter(fn (Memorial $page) => $page->isFamily($user))->pluck('id')->sort()->values()->all())->toBe($ids);
});
```

Change `tests/Pest.php`:

```diff
@@ -1,6 +1,9 @@
 <?php
 
+use App\Enums\LinkType;
+use App\Models\FamilyLink;
 use App\Models\Memorial;
 use App\Models\MemorialMember;
+use App\Models\Person;
 use App\Models\User;
 use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
@@ -33,2 +36,20 @@ function memberOf(Memorial $memorial, array $attributes = []): User
     return $user;
 }
+
+/**
+ * Someone added to the family tree from this page: passed away and only a name, unless told otherwise.
+ *
+ * @param  array<string, mixed>  $attributes
+ */
+function relativeOn(Memorial $memorial, array $attributes = []): Person
+{
+    return Person::factory()->create($attributes + ['home_memorial_id' => $memorial->id]);
+}
+
+/** Store a link as it is, without the rules of LinkPeople. */
+function linkUp(LinkType $type, Person $from, Person $to): FamilyLink
+{
+    return FamilyLink::query()->create([
+        'type' => $type, 'from_person_id' => $from->id, 'to_person_id' => $to->id, 'approved_at' => now(),
+    ]);
+}
```

- [ ] **Step 2: See it fail**

Run: `php artisan test --compact --filter=PeopleTest`
Expected: FAIL, class "App\Models\Person" not found.

- [ ] **Step 3: Write the switch, the fixed values and the tables**

Create `app/Enums/Gender.php`:

```php
<?php

namespace App\Enums;

/** Only for the right relation word; null on a person means "not known". */
enum Gender: string
{
    case Male = 'male';
    case Female = 'female';
}
```

Create `app/Enums/KinWords.php`:

```php
<?php

namespace App\Enums;

/** Which relation words a family uses, chosen by example. No religion is named or stored. */
enum KinWords: string
{
    /** দাদা, নানা, চাচা, ফুফু, খালা */
    case Dada = 'dada';
    /** ঠাকুরদা, দাদু, কাকা, পিসি, মাসি */
    case Thakurda = 'thakurda';
}
```

Create `app/Enums/LinkType.php`:

```php
<?php

namespace App\Enums;

/** The only two relations stored. Siblings, uncles and grandparents are worked out. */
enum LinkType: string
{
    /** From the parent to the child. */
    case ParentOf = 'parent_of';
    /** The smaller id first. */
    case SpouseOf = 'spouse_of';
}
```

Create `config/features.php`:

```php
<?php

return [

    /*
    | The family tree. Off: every tree address answers 404 and no page mentions it.
    */
    'family_tree' => (bool) env('FEATURE_FAMILY_TREE', false),

];
```

Create `database/migrations/2026_12_25_090000_create_people_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Everyone in a family tree, living or passed away. A memorial page is optional. */
    public function up(): void
    {
        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 26)->unique();
            // The page they were added from; its family looks after the entry.
            $table->foreignId('home_memorial_id')->index()->constrained('memorials')->cascadeOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('memorial_id')->nullable()->unique()->constrained()->nullOnDelete();
            // The account this person is; only that person sets it.
            $table->foreignId('user_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('name_bn', 120);
            $table->string('name_en', 120)->nullable();
            $table->string('gender', 6)->nullable();
            // No default: living or not is never guessed.
            $table->boolean('is_living');
            $table->smallInteger('birth_year')->nullable();
            $table->boolean('birth_about')->default(false);
            $table->smallInteger('death_year')->nullable();
            $table->boolean('death_about')->default(false);
            $table->timestamps();

            // Once in each page's tree: someone may be in their father's side and their mother's.
            $table->unique(['home_memorial_id', 'user_id']);
        });

        Schema::create('family_links', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10);
            $table->foreignId('from_person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('to_person_id')->index()->constrained('people')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['from_person_id', 'to_person_id', 'type']);
        });

        // Two entries for one person. Nothing uses it until "finding and merging repeats" is built.
        Schema::create('person_merge_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('duplicate_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10);
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_merge_requests');
        Schema::dropIfExists('family_links');
        Schema::dropIfExists('people');
    }
};
```

Create `database/migrations/2026_12_25_090001_add_family_tree_fields.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An invitation may say "you are this person".
        Schema::table('memorial_invites', function (Blueprint $table) {
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('kin_words', 10)->nullable();
        });
        // When a new member answered the one question about their mother's side.
        Schema::table('memorial_members', function (Blueprint $table) {
            $table->timestamp('asked_side_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('memorial_invites', fn (Blueprint $table) => $table->dropConstrainedForeignId('person_id'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('kin_words'));
        Schema::table('memorial_members', fn (Blueprint $table) => $table->dropColumn('asked_side_at'));
    }
};
```


- [ ] **Step 4: Write the models and the factory**

Create `app/Models/FamilyLink.php`:

```php
<?php

namespace App\Models;

use App\Enums\LinkType;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Parent of, or married to. It counts only once approved. Made only by App\Actions\LinkPeople.
 *
 * @property int $id
 * @property LinkType $type
 * @property int $from_person_id
 * @property int $to_person_id
 * @property int|null $requested_by
 * @property Carbon|null $approved_at
 */
#[Unguarded]
class FamilyLink extends Model
{
    /**
     * Approved links that touch any of these people.
     *
     * @param  Builder<FamilyLink>  $query
     * @param  list<int>  $ids
     * @return Builder<FamilyLink>
     */
    public function scopeTouching(Builder $query, array $ids): Builder
    {
        return $query->whereNotNull('approved_at')
            ->where(fn (Builder $either) => $either->whereIn('from_person_id', $ids)->orWhereIn('to_person_id', $ids));
    }

    /** @return BelongsTo<Person, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'from_person_id');
    }

    /** @return BelongsTo<Person, $this> */
    public function to(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'to_person_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => LinkType::class, 'approved_at' => 'datetime'];
    }
}
```

Change `app/Models/Memorial.php`:

```diff
@@ -7,4 +7,5 @@
 use App\Enums\MediaKind;
 use App\Enums\MediaStatus;
+use App\Enums\MemberStatus;
 use App\Enums\NotableField;
 use App\Enums\Visibility;
@@ -24,4 +25,5 @@
 use Illuminate\Database\Eloquent\Relations\HasOne;
 use Illuminate\Support\Carbon;
+use Illuminate\Support\Facades\DB;
 use Illuminate\Support\Str;
 
@@ -86,4 +88,8 @@ protected static function booted(): void
                 RenameMemorialMedia::dispatch($memorial->id);
             }
+            // The tree must agree on who is living, also once the page is gone.
+            if ($memorial->wasChanged('is_living')) {
+                Person::query()->where('memorial_id', $memorial->id)->update(['is_living' => $memorial->is_living]);
+            }
         });
 
@@ -91,4 +97,7 @@ protected static function booted(): void
         static::deleting(function (Memorial $memorial): void {
             $memorial->media()->each(fn (Media $media) => $media->delete());
+            // The names added from it go too (foreign key), except people with a page of their own.
+            $memorial->people()->whereNotNull('memorial_id')->where('memorial_id', '!=', $memorial->id)
+                ->update(['home_memorial_id' => DB::raw('memorial_id')]);
         });
     }
@@ -264,4 +273,28 @@ public function members(): HasMany
     }
 
+    /**
+     * Everyone added to the family tree from this page.
+     *
+     * @return HasMany<Person, $this>
+     */
+    public function people(): HasMany
+    {
+        return $this->hasMany(Person::class, 'home_memorial_id');
+    }
+
+    /**
+     * Pages whose family this person is in. The same rule as isFamily().
+     *
+     * @param  Builder<Memorial>  $query
+     * @return Builder<Memorial>
+     */
+    public function scopeFamilyOf(Builder $query, User $user): Builder
+    {
+        return $query->where(fn (Builder $either) => $either->where('owner_id', $user->id)
+            ->orWhere(fn (Builder $joined) => $joined->whereNull('notable_field')
+                ->where(fn (Builder $page) => $page->whereNull('subject_user_id')->orWhere('is_living', false))
+                ->whereHas('members', fn (Builder $member) => $member->where('status', MemberStatus::Active)->where('user_id', $user->id))));
+    }
+
     /** Has this person joined, on a page that can have members? */
     public function hasActiveMember(User $user): bool
```

Change `app/Models/MemorialInvite.php`:

```diff
@@ -18,4 +18,5 @@
  * @property string $token_hash
  * @property Carbon $expires_at
+ * @property int|null $person_id
  * @property int|null $used_by
  * @property Carbon|null $used_at
@@ -26,6 +27,6 @@ class MemorialInvite extends Model
     public const DAYS = 14;
 
-    /** Make an invitation; the returned secret goes in the link and is not kept. */
-    public static function issue(Memorial $memorial, User $by): string
+    /** Make an invitation, perhaps as someone in the tree; the returned secret goes in the link and is not kept. */
+    public static function issue(Memorial $memorial, User $by, ?Person $as = null): string
     {
         $token = Str::random(40);
@@ -33,4 +34,5 @@ public static function issue(Memorial $memorial, User $by): string
             'memorial_id' => $memorial->id,
             'created_by' => $by->id,
+            'person_id' => $as?->id,
             'token_hash' => hash('sha256', $token),
             'expires_at' => now()->addDays(self::DAYS),
```

Change `app/Models/MemorialMember.php`:

```diff
@@ -24,4 +24,5 @@
  * @property int|null $decided_by
  * @property Carbon|null $decided_at
+ * @property Carbon|null $asked_side_at
  */
 #[Unguarded]
@@ -88,5 +89,5 @@ public function inviter(): BelongsTo
     protected function casts(): array
     {
-        return ['status' => MemberStatus::class, 'decided_at' => 'datetime'];
+        return ['status' => MemberStatus::class, 'decided_at' => 'datetime', 'asked_side_at' => 'datetime'];
     }
 }
```

Create `app/Models/Person.php`:

```php
<?php

namespace App\Models;

use App\Enums\DatePrecision;
use App\Enums\Gender;
use Database\Factories\PersonFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
 * @property-read string $name
 * @property-read DatePrecision $birth_precision
 * @property-read DatePrecision $death_precision
 */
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

    /** Are they the person their home page is about? */
    public function isRoot(): bool
    {
        return $this->memorial_id !== null && $this->memorial_id === $this->home_memorial_id;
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
        ];
    }
}
```

Change `app/Models/User.php`:

```diff
@@ -3,4 +3,5 @@
 namespace App\Models;
 
+use App\Enums\KinWords;
 // use Illuminate\Contracts\Auth\MustVerifyEmail;
 use App\Notifications\ResetPasswordLink;
@@ -31,4 +32,5 @@
  * @property string|null $name
  * @property bool $is_admin
+ * @property KinWords|null $kin_words
  * @property Carbon|null $created_at
  */
@@ -50,4 +52,5 @@ protected function casts(): array
             'password' => 'hashed',
             'is_admin' => 'boolean',
+            'kin_words' => KinWords::class,
         ];
     }
```

Create `database/factories/PersonFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Models\Memorial;
use App\Models\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Someone who has passed away and has only a name.
 *
 * @extends Factory<Person>
 */
class PersonFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'home_memorial_id' => Memorial::factory(),
            'name_bn' => 'রহিম উদ্দিন',
            'gender' => Gender::Male,
            'is_living' => false,
        ];
    }

    public function living(): static
    {
        return $this->state(['is_living' => true]);
    }

    public function female(): static
    {
        return $this->state(['gender' => Gender::Female, 'name_bn' => 'সখিনা বেগম']);
    }
}
```

- [ ] **Step 5: Also**

Run: `php artisan migrate`. It only adds tables and columns. The switch stays off, so nothing changes on the site.

- [ ] **Step 6: See it pass, check everything**

Run at the same time:

```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact --parallel --processes=3
vendor/bin/phpstan analyse
```

Expected: all pass, 0 errors.

- [ ] **Step 7: Commit, tick the task in `.scratch/roadmap.md`, report and stop**

```bash
git add -A
git commit -m "feat: tables for the family tree, switched off" -m "Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>"
```

---

### Task 2: The rules for joining two people

**Files:**
- Create: `app/Actions/LinkPeople.php`, `lang/bn/tree.php`, `lang/en/tree.php`
- Modify: `app/Models/Person.php`
- Test: `tests/Feature/LinkPeopleTest.php`

**Interfaces:**
- Consumes: `Person`, `FamilyLink`, `LinkType`, `linkUp()`, `relativeOn()`.
- Produces: `LinkPeople::handle(LinkType $type, Person $from, Person $to, User $by): FamilyLink`. It throws `ValidationException` with key `relation` and a `tree.errors.*` text
- Produces: `Person::bornIn(): array{?int, bool}` (the year, and whether it is only about right)

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/LinkPeopleTest.php`:

```php
<?php

use App\Actions\LinkPeople;
use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Link two people as the owner of the first one's page. */
function joinUp(LinkType $type, Person $from, Person $to): FamilyLink
{
    return app(LinkPeople::class)->handle($type, $from, $to, $from->home->owner ?? User::factory()->create());
}

function expectRefused(string $why, LinkType $type, Person $from, Person $to): void
{
    expect(fn () => joinUp($type, $from, $to))->toThrow(ValidationException::class, __('tree.errors.'.$why));
}

it('joins a parent and a child, approved and once only', function () {
    $page = familyPage();
    [$father, $child] = [relativeOn($page), relativeOn($page)];

    $link = joinUp(LinkType::ParentOf, $father, $child);
    joinUp(LinkType::ParentOf, $father, $child);

    expect(FamilyLink::query()->count())->toBe(1)
        ->and($link->approved_at)->not->toBeNull()
        ->and([$link->from_person_id, $link->to_person_id])->toBe([$father->id, $child->id]);
});

it('keeps spouses the smaller id first, however they are given, and allows more than one', function () {
    $page = familyPage();
    [$a, $b, $c] = [relativeOn($page), relativeOn($page), relativeOn($page)];

    joinUp(LinkType::SpouseOf, $b, $a);
    joinUp(LinkType::SpouseOf, $a, $b);
    joinUp(LinkType::SpouseOf, $c, $a);

    expect(FamilyLink::query()->orderBy('id')->get()->map(fn ($link) => [$link->from_person_id, $link->to_person_id])->all())
        ->toBe([[$a->id, $b->id], [$a->id, $c->id]]);
});

it('refuses someone as their own relative', function () {
    $page = familyPage();
    $person = relativeOn($page);

    expectRefused('self', LinkType::SpouseOf, $person, $person);
});

it('refuses a third parent', function () {
    $page = familyPage();
    $child = relativeOn($page);
    joinUp(LinkType::ParentOf, relativeOn($page), $child);
    joinUp(LinkType::ParentOf, relativeOn($page), $child);

    expectRefused('two_parents', LinkType::ParentOf, relativeOn($page), $child);
});

it('refuses anyone as their own ancestor, however far up', function () {
    $page = familyPage();
    [$great, $grand, $parent, $child] = [relativeOn($page), relativeOn($page), relativeOn($page), relativeOn($page)];
    joinUp(LinkType::ParentOf, $great, $grand);
    joinUp(LinkType::ParentOf, $grand, $parent);
    joinUp(LinkType::ParentOf, $parent, $child);

    expectRefused('mismatch', LinkType::ParentOf, $child, $great);
    expectRefused('mismatch', LinkType::ParentOf, $grand, $great);
});

it('refuses a parent and child as spouses, either way round', function () {
    $page = familyPage();
    [$parent, $child, $wife, $husband] = [relativeOn($page), relativeOn($page), relativeOn($page), relativeOn($page)];
    joinUp(LinkType::ParentOf, $parent, $child);
    joinUp(LinkType::SpouseOf, $wife, $husband);

    expectRefused('mismatch', LinkType::SpouseOf, $child, $parent);
    expectRefused('mismatch', LinkType::ParentOf, $wife, $husband);
    expectRefused('mismatch', LinkType::ParentOf, $husband, $wife);
});

it('refuses a parent born after the child only when both years are sure', function () {
    $page = familyPage();
    $child = relativeOn($page, ['birth_year' => 1950]);

    expectRefused('parent_younger', LinkType::ParentOf, relativeOn($page, ['birth_year' => 1951]), $child);
    joinUp(LinkType::ParentOf, relativeOn($page, ['birth_year' => 1951, 'birth_about' => true]), $child);

    expect(FamilyLink::query()->count())->toBe(1);
});

it('takes the year from the page when a person has one', function () {
    $page = familyPage();
    $born1948 = Person::ofPage($page);
    $born1948->update(['birth_year' => 1900]);

    expectRefused('parent_younger', LinkType::ParentOf, $born1948, relativeOn($page, ['birth_year' => 1940]));
});

it('joins two pages only when one person looks after both', function () {
    $page = familyPage();
    $root = Person::ofPage($page);
    $mine = Person::ofPage(familyPage(['owner_id' => $page->owner_id]));
    $theirs = Person::ofPage(familyPage());

    joinUp(LinkType::SpouseOf, $root, $mine);
    expectRefused('other_page', LinkType::SpouseOf, $root, $theirs);

    // Two pages nobody looks after have no owner in common.
    $orphans = [Person::ofPage(Memorial::factory()->create()), Person::ofPage(Memorial::factory()->create())];
    expectRefused('other_page', LinkType::SpouseOf, ...$orphans);
});

it('joins someone added on a person\'s own page to that person', function () {
    $page = familyPage();
    $own = familyPage();
    $person = relativeOn($page, ['memorial_id' => $own->id]);
    $addedThere = relativeOn($own);

    joinUp(LinkType::ParentOf, $addedThere, $person);

    expect(FamilyLink::query()->count())->toBe(1);
});

it('locks the page before it looks at the rules', function () {
    $page = familyPage();
    [$father, $child] = [relativeOn($page), relativeOn($page)];
    $owner = $page->owner ?? User::factory()->create();
    DB::enableQueryLog();

    app(LinkPeople::class)->handle(LinkType::ParentOf, $father, $child, $owner);

    $queries = array_column(DB::getQueryLog(), 'query');
    expect($queries[0])->toContain('"memorials"')->toContain('for update');
});
```

- [ ] **Step 2: See it fail**

Run: `php artisan test --compact --filter=LinkPeopleTest`
Expected: FAIL, class "App\Actions\LinkPeople" not found.

- [ ] **Step 3: Write the action, the year helper and the words**

Create `app/Actions/LinkPeople.php`:

```php
<?php

namespace App\Actions;

use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Join two people as parent and child, or as spouses. The only place a link is made, so the
 * rules of a family cannot be broken by any screen. The caller checks who may ask for it.
 *
 * Both must belong to one page, or to pages with one owner: only then is the link approved
 * by being made. Asking another page's owner is not built yet.
 */
class LinkPeople
{
    public function handle(LinkType $type, Person $from, Person $to, User $by): FamilyLink
    {
        return DB::transaction(function () use ($type, $from, $to, $by): FamilyLink {
            // The pages first, always in the same order: two taps at once cannot both pass a rule.
            $pageIds = array_unique([...$from->pageIds(), ...$to->pageIds()]);
            $owners = Memorial::query()->whereKey($pageIds)->orderBy('id')->lockForUpdate()->pluck('owner_id', 'id');

            if ($from->is($to)) {
                $this->refuse('self');
            }
            $this->checkPages($from, $to, $owners->all());

            if ($type === LinkType::ParentOf) {
                $this->checkParent($from, $to);
            } else {
                if ($this->linked(LinkType::ParentOf, $from, $to) || $this->linked(LinkType::ParentOf, $to, $from)) {
                    $this->refuse('mismatch');
                }
                [$from, $to] = $from->id < $to->id ? [$from, $to] : [$to, $from];
            }

            return FamilyLink::query()->firstOrCreate(
                ['type' => $type, 'from_person_id' => $from->id, 'to_person_id' => $to->id],
                ['requested_by' => $by->id, 'approved_at' => now()],
            );
        });
    }

    /** @param array<int, int|null> $owners */
    private function checkPages(Person $from, Person $to, array $owners): void
    {
        if (array_intersect($from->pageIds(), $to->pageIds()) !== []) {
            return;
        }

        $owner = $owners[$from->home_memorial_id] ?? null;
        if ($owner === null || $owner !== ($owners[$to->home_memorial_id] ?? null)) {
            $this->refuse('other_page');
        }
    }

    private function checkParent(Person $parent, Person $child): void
    {
        if ($this->linked(LinkType::SpouseOf, $parent, $child) || $this->linked(LinkType::SpouseOf, $child, $parent)
            || $this->isAncestor($child, $parent)) {
            $this->refuse('mismatch');
        }

        $parents = FamilyLink::query()->where('type', LinkType::ParentOf)->where('to_person_id', $child->id)->pluck('from_person_id');
        if ($parents->count() >= 2 && ! $parents->contains($parent->id)) {
            $this->refuse('two_parents');
        }

        [$parentYear, $parentAbout] = $parent->bornIn();
        [$childYear, $childAbout] = $child->bornIn();
        if ($parentYear !== null && $childYear !== null && ! $parentAbout && ! $childAbout && $parentYear > $childYear) {
            $this->refuse('parent_younger');
        }
    }

    private function linked(LinkType $type, Person $from, Person $to): bool
    {
        return FamilyLink::query()->where('type', $type)->where('from_person_id', $from->id)->where('to_person_id', $to->id)->exists();
    }

    /** Climb from someone, one generation at a time, looking for the other. */
    private function isAncestor(Person $ancestor, Person $of): bool
    {
        $seen = [];
        $ids = [$of->id];
        while ($ids !== []) {
            $seen = [...$seen, ...$ids];
            $ids = FamilyLink::query()->where('type', LinkType::ParentOf)->whereIn('to_person_id', $ids)
                ->whereNotIn('from_person_id', $seen)->distinct()->pluck('from_person_id')->all();
            if (in_array($ancestor->id, $ids, true)) {
                return true;
            }
        }

        return false;
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['relation' => __('tree.errors.'.$why)]);
    }
}
```

Change `app/Models/Person.php`:

```diff
@@ -86,4 +86,16 @@ public function pageIds(): array
     }
 
+    /**
+     * The year they were born and whether it is only "about"; their page knows best.
+     *
+     * @return array{0: int|null, 1: bool}
+     */
+    public function bornIn(): array
+    {
+        return $this->memorial !== null
+            ? [$this->memorial->birth_year, $this->memorial->birth_precision === DatePrecision::About]
+            : [$this->birth_year, $this->birth_about];
+    }
+
     /**
      * The name in the visitor's language; Bangla when there is no English name.
```

Create `lang/bn/tree.php`:

```php
<?php

return [
    'errors' => [
        'self' => 'নিজের সাথে নিজের সম্পর্ক হয় না।',
        'mismatch' => 'এভাবে যোগ করলে সম্পর্ক মেলে না। আবার দেখে নিন।',
        'two_parents' => 'বাবা ও মা দুজনেই গাছে আছেন।',
        'parent_younger' => 'বাবা বা মায়ের জন্মের বছর সন্তানের পরে হতে পারে না।',
        'other_page' => 'দুটি পাতার দায়িত্ব একজনের কাছে থাকলেই শুধু তাঁদের যুক্ত করা যায়।',
    ],
];
```

Create `lang/en/tree.php`:

```php
<?php

return [
    'errors' => [
        'self' => 'Nobody can be their own relative.',
        'mismatch' => 'These relations do not fit together. Please check again.',
        'two_parents' => 'Both parents are already in the tree.',
        'parent_younger' => 'A parent cannot be born after their child.',
        'other_page' => 'People on two pages can be joined only when one person looks after both.',
    ],
];
```

- [ ] **Step 4: See it pass, check everything**

Run at the same time:

```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact --parallel --processes=3
vendor/bin/phpstan analyse
```

Expected: all pass, 0 errors.

- [ ] **Step 5: Commit, tick the task in `.scratch/roadmap.md`, report and stop**

```bash
git add -A
git commit -m "feat: rules for joining people in the tree" -m "Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>"
```

---

### Task 3: Who sees whom, and who may do what

**Files:**
- Create: `app/Policies/PersonPolicy.php`, `app/Support/FamilyTree.php`
- Modify: `app/Policies/MemorialPolicy.php`
- Test: `tests/Feature/FamilyTreeTest.php`

**Interfaces:**
- Consumes: `Person::ofPage()`, `pageIds()`, `FamilyLink::touching()`, `Memorial::familyOf()`, `Memorial::publiclyListed()`.
- Produces: `FamilyTree::open(Memorial $page, ?User $viewer): self`; properties `$people` (by id), `$root`, `$you`, `$page`, `$viewer`
- Produces: `find(string $slug): ?Person`, `pageOf(Person): ?Memorial`, `shown(Person): Person|Memorial`, `isFamily()`, `hasRelatives()`, `isInFamilyOf(Person)`, `areSpouses(Person, Person)`
- Produces: `parentsOf`, `childrenOf`, `spousesOf`, `partnersOf`, `siblingsOf` (each `Person` to `Collection<int, Person>`)
- Produces: `PersonPolicy`: `view, update, updateFacts, remove, claim, invite, makePage, connectPage`; `MemorialPolicy::growTree`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/FamilyTreeTest.php`:

```php
<?php

use App\Actions\DeleteUser;
use App\Actions\LeaveFamily;
use App\Actions\TransferMemorial;
use App\Enums\LinkType;
use App\Enums\TransferKind;
use App\Enums\Visibility;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use Illuminate\Support\Facades\DB;

/** @return list<string> the names this viewer sees, in order */
function namesSeen(Memorial $page, ?User $viewer = null): array
{
    return FamilyTree::open($page->refresh(), $viewer)->people->map(fn (Person $person) => $person->name_bn)->sort()->values()->all();
}

function publicPage(string $name = 'মালেক'): Memorial
{
    return Memorial::factory()->create(['owner_id' => User::factory()->create()->id, 'name_bn' => $name]);
}

/**
 * A child of the page's person.
 *
 * @param  array<string, mixed>  $attributes
 */
function childOn(Memorial $page, string $name, array $attributes = []): Person
{
    $child = relativeOn($page, ['name_bn' => $name] + $attributes);
    linkUp(LinkType::ParentOf, Person::ofPage($page), $child);

    return $child;
}

it('shows a stranger the passed away and never the living', function () {
    $page = publicPage();
    childOn($page, 'হাসান');
    childOn($page, 'কামাল', ['is_living' => true]);

    expect(namesSeen($page))->toBe(['মালেক', 'হাসান'])
        ->and(namesSeen($page, User::factory()->create()))->toBe(['মালেক', 'হাসান'])
        ->and(namesSeen($page, User::factory()->create(['is_admin' => true])))->toBe(['মালেক', 'হাসান'])
        ->and(namesSeen($page, $page->owner))->toBe(['কামাল', 'মালেক', 'হাসান'])
        ->and(namesSeen($page, memberOf($page)))->toBe(['কামাল', 'মালেক', 'হাসান']);
});

it('shows someone only waiting to join no more than a stranger', function () {
    $page = publicPage();
    childOn($page, 'কামাল', ['is_living' => true]);

    expect(namesSeen($page, memberOf($page, ['status' => 'pending'])))->toBe(['মালেক']);
});

it('does not show anyone who is reached only through a hidden person', function () {
    $page = publicPage();
    $kamal = childOn($page, 'কামাল', ['is_living' => true]);
    linkUp(LinkType::ParentOf, $kamal, relativeOn($page, ['name_bn' => 'শিশু']));

    expect(namesSeen($page))->toBe(['মালেক'])
        ->and(namesSeen($page, $page->owner))->toBe(['কামাল', 'মালেক', 'শিশু']);
});

it('follows a name when the family corrects living or passed away', function () {
    $page = publicPage();
    $kamal = childOn($page, 'কামাল', ['is_living' => true]);

    $kamal->update(['is_living' => false]);
    expect(namesSeen($page))->toContain('কামাল');

    $kamal->update(['is_living' => true]);
    expect(namesSeen($page))->not->toContain('কামাল');
});

it('hides a relative whose own page is not for everyone, and one who has not consented', function (Closure $change, bool $seen) {
    $page = publicPage();
    $own = publicPage('রাবেয়া');
    childOn($page, 'রাবেয়া', ['memorial_id' => $own->id]);
    $change($own);

    expect(in_array('রাবেয়া', namesSeen($page), true))->toBe($seen)
        ->and(namesSeen($page, $page->owner))->toContain('রাবেয়া');
})->with([
    'public' => [fn (Memorial $own) => null, true],
    'family only' => [fn (Memorial $own) => $own->update(['visibility' => Visibility::Family]), false],
    'link only' => [fn (Memorial $own) => $own->update(['visibility' => Visibility::Link]), false],
    'living, no consent' => [fn (Memorial $own) => $own->update(['is_living' => true]), false],
    'living, consented' => [fn (Memorial $own) => $own->update(['is_living' => true, 'living_consent_at' => now()]), true],
    'the notable switch is off' => [fn (Memorial $own) => $own->update(['notable_field' => 'poet']), false],
]);

it('gives the family the entry of a relative whose page they may not open, without the page', function () {
    $page = publicPage();
    $own = publicPage('পাতার নাম');
    $own->update(['visibility' => Visibility::Family]);
    $entry = childOn($page, 'গাছের নাম', ['memorial_id' => $own->id]);

    $tree = FamilyTree::open($page, $page->owner);
    $seen = $tree->people[$entry->id];
    expect($tree->pageOf($seen))->toBeNull()
        ->and($tree->shown($seen)->name_bn)->toBe('গাছের নাম');

    $tree = FamilyTree::open($page, memberOf($own));
    expect($tree->shown($tree->people[$entry->id])->name_bn)->toBe('পাতার নাম');
});

it('shows a family-only page\'s names to its family alone, even through a public page', function () {
    $public = publicPage();
    $private = familyPage(['owner_id' => $public->owner_id]);
    $root = Person::ofPage($public);
    $name = relativeOn($private, ['name_bn' => 'গোপন']);
    linkUp(LinkType::SpouseOf, $root, $name);

    expect(namesSeen($public))->toBe(['মালেক'])
        ->and(namesSeen($public, $public->owner))->toContain('গোপন');
});

it('does not carry the living of one side to the other', function () {
    $father = publicPage('দাদা');
    $mother = Memorial::factory()->create(['owner_id' => $father->owner_id, 'name_bn' => 'নানা']);
    linkUp(LinkType::SpouseOf, Person::ofPage($father), Person::ofPage($mother));
    childOn($father, 'চাচা', ['is_living' => true]);
    childOn($mother, 'মামা', ['is_living' => true]);
    $fathersSide = memberOf($father);
    $both = memberOf($father);
    $mother->members()->create(['user_id' => $both->id, 'status' => 'active']);

    expect(namesSeen($father, $fathersSide))->toBe(['চাচা', 'দাদা', 'নানা'])
        ->and(namesSeen($mother, $fathersSide))->toBe(['চাচা', 'দাদা', 'নানা'])
        ->and(namesSeen($father, $both))->toBe(['চাচা', 'দাদা', 'নানা', 'মামা']);
});

it('keeps the tree with the page when its owner changes', function () {
    $page = publicPage();
    $kamal = childOn($page, 'কামাল', ['is_living' => true, 'added_by' => $page->owner_id]);
    [$old, $new] = [$page->owner, memberOf($page)];

    app(TransferMemorial::class)->handle($page, $new, TransferKind::Owner, $old);
    $kamal->refresh();

    expect(namesSeen($page, $new))->toContain('কামাল')
        ->and($new->can('remove', $kamal))->toBeTrue()
        ->and($old->fresh()?->can('remove', $kamal))->toBeTrue();
});

it('keeps an account\'s people for the family once the account is gone, or the member has left', function () {
    $page = publicPage();
    $leaver = memberOf($page);
    $kamal = childOn($page, 'কামাল', ['is_living' => true, 'added_by' => $leaver->id]);

    app(LeaveFamily::class)->handle($page->members()->firstOrFail(), takeAway: true);
    expect(namesSeen($page, $leaver))->not->toContain('কামাল')
        ->and($leaver->can('view', $kamal))->toBeFalse()
        ->and($leaver->can('update', $kamal))->toBeFalse();

    app(DeleteUser::class)->handle($leaver);
    expect(namesSeen($page, $page->owner))->toContain('কামাল');
});

it('lets each person change only what is theirs to change', function () {
    $page = publicPage();
    [$owner, $adder, $other, $self] = [$page->owner, memberOf($page), memberOf($page), memberOf($page)];
    $stranger = User::factory()->create(['is_admin' => true]);
    $kamal = childOn($page, 'কামাল', ['is_living' => true, 'added_by' => $adder->id, 'user_id' => $self->id]);
    $may = fn (string $what): array => array_map(fn (?User $user) => $user?->can($what, $kamal), [$owner, $adder, $other, $self, $stranger]);

    expect($may('view'))->toBe([true, true, true, true, false])
        ->and($may('update'))->toBe([true, true, false, true, false])
        ->and($may('remove'))->toBe([true, true, false, true, false])
        // Marking someone with an account as passed away would show their name to everyone.
        ->and($may('updateFacts'))->toBe([true, false, false, false, false])
        ->and($may('claim'))->toBe([false, false, false, false, false]);

    $kamal->update(['user_id' => null]);
    $kamal->refresh();
    expect($may('claim'))->toBe([true, true, true, true, false])
        ->and($may('invite'))->toBe([true, true, true, true, false])
        ->and($may('updateFacts'))->toBe([true, true, false, false, false])
        ->and($may('makePage'))->toBe([false, false, false, false, false]);

    relativeOn($page, ['is_living' => true, 'user_id' => $other->id]);
    expect($other->can('claim', $kamal))->toBeFalse();
});

it('never removes the person a page is about from their own tree', function () {
    $page = publicPage();

    expect($page->owner?->can('remove', Person::ofPage($page)))->toBeFalse();
});

it('starts a tree only on a page someone looks after', function () {
    $own = Memorial::factory()->familyOnly()->living()->create();
    $own->update(['owner_id' => User::factory()->create()->id]);
    $own->update(['subject_user_id' => $own->owner_id]);
    $page = publicPage();
    $member = memberOf($page);

    expect($own->refresh()->owner?->can('growTree', $own))->toBeTrue()
        ->and($member->can('growTree', $page))->toBeTrue()
        ->and(User::factory()->create()->can('growTree', $page))->toBeFalse();

    $page->update(['owner_id' => null]);
    expect($member->can('growTree', $page->refresh()))->toBeFalse();
});

it('knows parents, children, siblings and partners', function () {
    $page = publicPage();
    $root = Person::ofPage($page);
    [$mother, $father] = [relativeOn($page, ['name_bn' => 'মা', 'gender' => 'female']), relativeOn($page, ['name_bn' => 'বাবা'])];
    $brother = relativeOn($page, ['name_bn' => 'ভাই']);
    $wife = relativeOn($page, ['name_bn' => 'স্ত্রী', 'gender' => 'female']);
    foreach ([$root, $brother] as $child) {
        linkUp(LinkType::ParentOf, $mother, $child);
        linkUp(LinkType::ParentOf, $father, $child);
    }
    linkUp(LinkType::SpouseOf, $root, $wife);
    childOn($page, 'ছোট', ['birth_year' => 1980]);
    childOn($page, 'বড়', ['birth_year' => 1970]);
    childOn($page, 'অজানা');

    $tree = FamilyTree::open($page, null);
    $names = fn ($people): array => $people->pluck('name_bn')->all();
    expect($names($tree->parentsOf($root)))->toBe(['বাবা', 'মা'])
        ->and($names($tree->childrenOf($root)))->toBe(['বড়', 'ছোট', 'অজানা'])
        ->and($names($tree->siblingsOf($root)))->toBe(['ভাই'])
        ->and($names($tree->partnersOf($root)))->toBe(['স্ত্রী'])
        ->and($names($tree->partnersOf($father)))->toBe(['মা'])
        ->and($tree->areSpouses($father, $mother))->toBeFalse()
        ->and($tree->areSpouses($wife, $root))->toBeTrue();
});

it('opens a page of 500 people in under 20 queries', function () {
    $page = publicPage();
    $root = Person::ofPage($page);
    $rows = Person::factory()->count(499)->make(['home_memorial_id' => $page->id])
        ->map(fn (Person $person, int $i) => $person->getAttributes() + ['slug' => sprintf('slug%022d', $i), 'created_at' => now(), 'updated_at' => now()]);
    Person::query()->insert($rows->all());
    DB::table('family_links')->insert(Person::query()->whereKeyNot($root->id)->pluck('id')
        ->map(fn (int $id) => ['type' => 'parent_of', 'from_person_id' => $root->id, 'to_person_id' => $id, 'approved_at' => now()])->all());
    DB::enableQueryLog();

    expect(FamilyTree::open($page, null)->people)->toHaveCount(500)
        ->and(count(DB::getQueryLog()))->toBeLessThan(20);
});
```

- [ ] **Step 2: See it fail**

Run: `php artisan test --compact --filter=FamilyTreeTest`
Expected: FAIL, class "App\Support\FamilyTree" not found.

- [ ] **Step 3: Write the tree and the policies**

Change `app/Policies/MemorialPolicy.php`:

```diff
@@ -121,4 +121,10 @@ public function invite(User $user, Memorial $memorial): bool
     }
 
+    /** Add people to the family tree: the page's family, also on one's own page. Not on a page with no owner. */
+    public function growTree(User $user, Memorial $memorial): bool
+    {
+        return $memorial->owner_id !== null && $memorial->notable_field === null && $memorial->isFamily($user);
+    }
+
     /** Remove a relative, or answer anyone who asks to join. */
     public function manageMembers(User $user, Memorial $memorial): bool
```

Create `app/Policies/PersonPolicy.php`:

```php
<?php

namespace App\Policies;

use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;

/**
 * Who may open and change an entry in the family tree. Seeing someone in the drawn tree is
 * decided by App\Support\FamilyTree; an admin who is not family has no rights here.
 *
 * - The family of the page an entry was added from may open it and add relatives.
 * - The page's owner may correct or remove anyone; a member only those they added.
 * - The person themselves may correct their name and take themselves out.
 */
class PersonPolicy
{
    public function view(User $user, Person $person): bool
    {
        return $person->user_id === $user->id || $person->home->isFamily($user) || $person->memorial?->isFamily($user) === true;
    }

    public function update(User $user, Person $person): bool
    {
        return $person->user_id === $user->id || $this->looksAfter($user, $person);
    }

    /**
     * Correct more than the name. Marking someone as passed away shows their name to visitors,
     * so for someone who has an account here only the page's owner may do it.
     */
    public function updateFacts(User $user, Person $person): bool
    {
        return $person->user_id !== null ? $person->home->owner_id === $user->id : $this->looksAfter($user, $person);
    }

    /** The person a page is about stays in that page's tree. */
    public function remove(User $user, Person $person): bool
    {
        return ! $person->isRoot() && $this->update($user, $person);
    }

    /** "এটি আমি": a living entry nobody has claimed, once in each page's tree. */
    public function claim(User $user, Person $person): bool
    {
        return $this->isUnclaimed($person) && $person->home->isFamily($user)
            && $person->home->people()->where('user_id', $user->id)->doesntExist();
    }

    /** Send a link to join as this person. */
    public function invite(User $user, Person $person): bool
    {
        return $this->isUnclaimed($person) && $person->home->takesMembers() && $person->home->isFamily($user);
    }

    /** Make a memorial page for someone who has passed away. */
    public function makePage(User $user, Person $person): bool
    {
        return ! $person->is_living && $person->memorial_id === null && $person->home->isFamily($user);
    }

    /** Give the entry a page the user already looks after. */
    public function connectPage(User $user, Person $person, ?Memorial $memorial = null): bool
    {
        return ! $person->is_living && $person->memorial_id === null && $this->looksAfter($user, $person)
            && ($memorial === null || ($memorial->owner_id === $user->id && $memorial->notable_field === null && ! $memorial->isOwnPageWhileAlive()));
    }

    private function isUnclaimed(Person $person): bool
    {
        return $person->is_living && $person->user_id === null && $person->memorial_id === null;
    }

    private function looksAfter(User $user, Person $person): bool
    {
        return $person->home->owner_id === $user->id || ($person->added_by === $user->id && $person->home->isFamily($user));
    }
}
```

Create `app/Support/FamilyTree.php`:

```php
<?php

namespace App\Support;

use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * A page's family tree as one viewer may see it. Everything a screen shows comes from here, so
 * a hidden person is never in a view at all.
 *
 * Someone is visible when the viewer is family of the page they were added from or of their own
 * page; when their own page is publicly listed; or when they have passed away, have only a name,
 * and were added from a page this viewer may open. The walk goes only from one visible person to
 * the next, so nothing shows that somebody is missing.
 *
 * The caller has already checked that the viewer may open the page itself.
 */
class FamilyTree
{
    /** How far to follow links into other pages. Each round is two or three queries. */
    private const ROUNDS = 5;

    /** @var Collection<int, Person> everyone this viewer sees, by id */
    public Collection $people;

    public ?Person $root = null;

    /** The viewer's own entry, if they are in this tree. */
    public ?Person $you = null;

    /** @var array<int, list<int>> */
    private array $parents = [];

    /** @var array<int, list<int>> */
    private array $children = [];

    /** @var array<int, list<int>> */
    private array $spouses = [];

    /** @var list<int> pages whose family the viewer is in */
    private array $familyPages = [];

    /** @var list<int> pages anyone may open */
    private array $listedPages = [];

    private function __construct(public readonly Memorial $page, public readonly ?User $viewer)
    {
        $this->people = new Collection;
    }

    public static function open(Memorial $page, ?User $viewer): self
    {
        $tree = new self($page, $viewer);
        $root = Person::query()->where('memorial_id', $page->id)->first();
        if ($root !== null) {
            $tree->load($root);
        }

        return $tree;
    }

    /** Is the viewer family of the page that is open? */
    public function isFamily(): bool
    {
        return in_array($this->page->id, $this->familyPages, true) || $this->page->isFamily($this->viewer);
    }

    /** Is there anyone besides the person of the page? */
    public function hasRelatives(): bool
    {
        return $this->people->count() > 1;
    }

    public function find(string $slug): ?Person
    {
        return $this->people->firstWhere('slug', $slug);
    }

    /** Their own page, if this viewer may open it. */
    public function pageOf(Person $person): ?Memorial
    {
        return $person->memorial_id !== null && $this->mayOpen($person->memorial_id) ? $person->memorial : null;
    }

    /** Where the name, years and living state come from: their page when it may be opened. */
    public function shown(Person $person): Person|Memorial
    {
        return $this->pageOf($person) ?? $person;
    }

    /** May this viewer change things around this person? */
    public function isInFamilyOf(Person $person): bool
    {
        return array_intersect($person->pageIds(), $this->familyPages) !== [];
    }

    /** @return Collection<int, Person> the father first */
    public function parentsOf(Person $person): Collection
    {
        return $this->pick($this->parents[$person->id] ?? [])
            ->sortBy(fn (Person $parent): array => [match ($parent->gender?->value) {
                'male' => 0, 'female' => 1, default => 2
            }, $parent->id])->values();
    }

    /** @return Collection<int, Person> the oldest first, unknown years last */
    public function childrenOf(Person $person): Collection
    {
        return $this->byAge($this->children[$person->id] ?? []);
    }

    /** @return Collection<int, Person> */
    public function spousesOf(Person $person): Collection
    {
        return $this->pick($this->spouses[$person->id] ?? []);
    }

    /**
     * Spouses, then anyone they have a child with.
     *
     * @return Collection<int, Person>
     */
    public function partnersOf(Person $person): Collection
    {
        $ids = $this->spouses[$person->id] ?? [];
        foreach ($this->children[$person->id] ?? [] as $child) {
            $ids = [...$ids, ...array_diff($this->parents[$child], [$person->id])];
        }

        return $this->pick(array_values(array_unique($ids)));
    }

    /** @return Collection<int, Person> */
    public function siblingsOf(Person $person): Collection
    {
        $ids = [];
        foreach ($this->parents[$person->id] ?? [] as $parent) {
            $ids = [...$ids, ...array_diff($this->children[$parent], [$person->id])];
        }

        return $this->byAge(array_values(array_unique($ids)));
    }

    public function areSpouses(Person $a, Person $b): bool
    {
        return in_array($b->id, $this->spouses[$a->id] ?? [], true);
    }

    private function load(Person $root): void
    {
        $people = [$root->id => $root];
        $links = [];
        $seen = [];
        $pages = $root->pageIds();

        for ($round = 0; $pages !== [] && $round < self::ROUNDS; $round++) {
            $new = Person::query()->whereNotIn('id', array_keys($people))
                ->where(fn ($query) => $query->whereIn('home_memorial_id', $pages)->orWhereIn('memorial_id', $pages))->get()->keyBy('id')->all();
            if ($round === 0) {
                $new[$root->id] = $root;
            }
            $people += $new;

            $far = [];
            foreach (FamilyLink::query()->touching(array_keys($new))->get() as $link) {
                $links[$link->id] = $link;
                $far = [...$far, $link->from_person_id, $link->to_person_id];
            }
            $far = array_values(array_diff(array_unique($far), array_keys($people)));
            if ($far !== []) {
                $people += Person::query()->whereKey($far)->get()->keyBy('id')->all();
            }

            $seen = [...$seen, ...$pages];
            $pages = array_values(array_diff($this->pagesOf($people), $seen));
        }

        $this->keepVisible($root, $people, $links);
    }

    /**
     * @param  array<int, Person>  $people
     * @param  array<int, FamilyLink>  $links
     */
    private function keepVisible(Person $root, array $people, array $links): void
    {
        $pages = $this->pagesOf($people);
        $this->listedPages = array_values(Memorial::query()->publiclyListed()->whereKey($pages)->pluck('id')->all());
        $this->familyPages = $this->viewer === null ? []
            : array_values(Memorial::query()->familyOf($this->viewer)->whereKey($pages)->pluck('id')->all());

        $visible = array_filter($people, $this->sees(...));
        $next = [];
        foreach ($links as $link) {
            [$from, $to] = [$link->from_person_id, $link->to_person_id];
            if (isset($visible[$from], $visible[$to])) {
                $next[$from][] = $to;
                $next[$to][] = $from;
            }
        }

        $reached = [$root->id => $visible[$root->id]];
        $queue = [$root->id];
        while ($queue !== []) {
            foreach ($next[array_shift($queue)] ?? [] as $id) {
                if (! isset($reached[$id])) {
                    $reached[$id] = $visible[$id];
                    $queue[] = $id;
                }
            }
        }

        foreach ($links as $link) {
            [$from, $to] = [$link->from_person_id, $link->to_person_id];
            if (! isset($reached[$from], $reached[$to])) {
                continue;
            }
            if ($link->type === LinkType::ParentOf) {
                $this->children[$from][] = $to;
                $this->parents[$to][] = $from;
            } else {
                $this->spouses[$from][] = $to;
                $this->spouses[$to][] = $from;
            }
        }

        $this->root = $root;
        $this->people = (new \Illuminate\Database\Eloquent\Collection($reached))->load('memorial.portrait')->keyBy('id')->toBase();
        // Someone in two joined trees may have an entry in each: the one of this page comes first.
        $this->you = $this->viewer === null ? null : $this->people->where('user_id', $this->viewer->id)
            ->sortBy(fn (Person $person): int => $person->home_memorial_id === $this->page->id ? 0 : 1)->first();
    }

    private function sees(Person $person): bool
    {
        if (in_array($person->home_memorial_id, $this->familyPages, true)) {
            return true;
        }

        return $person->memorial_id !== null ? $this->mayOpen($person->memorial_id)
            : ! $person->is_living && $this->mayOpen($person->home_memorial_id);
    }

    private function mayOpen(int $pageId): bool
    {
        return $pageId === $this->page->id || in_array($pageId, $this->familyPages, true) || in_array($pageId, $this->listedPages, true);
    }

    /**
     * @param  array<int, Person>  $people
     * @return list<int>
     */
    private function pagesOf(array $people): array
    {
        $pages = [];
        foreach ($people as $person) {
            foreach ($person->pageIds() as $id) {
                $pages[$id] = $id;
            }
        }

        return array_values($pages);
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Person>
     */
    private function pick(array $ids): Collection
    {
        return $this->people->only($ids)->sortKeys()->values();
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Person>
     */
    private function byAge(array $ids): Collection
    {
        return $this->pick($ids)->sortBy(fn (Person $person): array => [$this->shown($person)->birth_year ?? 9999, $person->id])->values();
    }
}
```

- [ ] **Step 4: Also**

This is the privacy heart of the feature. No screen may read `people` or `family_links` in any other way.

- [ ] **Step 5: See it pass, check everything**

Run at the same time:

```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact --parallel --processes=3
vendor/bin/phpstan analyse
```

Expected: all pass, 0 errors.

- [ ] **Step 6: Commit, tick the task in `.scratch/roadmap.md`, report and stop**

```bash
git add -A
git commit -m "feat: who sees whom in the family tree" -m "Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>"
```

---

### Task 4: What relatives are called

**Files:**
- Create: `app/Support/Kinship.php`, `lang/bn/kinship.php`, `lang/en/kinship.php`
- Test: `tests/Feature/KinshipTest.php`

**Interfaces:**
- Consumes: `FamilyTree::parentsOf()` and its sisters, `KinWords`, `Gender`.
- Produces: `new Kinship(FamilyTree $tree, Person $from, KinWords $set)`, `name(Person): ?string` (null for `$from`), `Kinship::possessive(string): string`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/KinshipTest.php`:

```php
<?php

use App\Enums\Gender;
use App\Enums\KinWords;
use App\Enums\LinkType;
use App\Models\Memorial;
use App\Models\Person;
use App\Support\FamilyTree;
use App\Support\Kinship;

/**
 * Build a path from "me" one step at a time ("father.brother.son") and say what the last one is called.
 */
function called(string $path, KinWords $set = KinWords::Dada): ?string
{
    $page = Memorial::factory()->create();
    $me = Person::ofPage($page);
    $at = $me;
    foreach (explode('.', $path) as $step) {
        $gender = match ($step) {
            'father', 'brother', 'son', 'husband' => Gender::Male,
            'mother', 'sister', 'daughter', 'wife' => Gender::Female,
            default => null,
        };
        $next = relativeOn($page, ['gender' => $gender]);
        if (in_array($step, ['father', 'mother', 'parent'], true)) {
            linkUp(LinkType::ParentOf, $next, $at);
        } elseif (in_array($step, ['son', 'daughter', 'child'], true)) {
            linkUp(LinkType::ParentOf, $at, $next);
        } elseif (in_array($step, ['husband', 'wife', 'spouse'], true)) {
            linkUp(LinkType::SpouseOf, $at, $next);
        } else {
            $parent = relativeOn($page, ['gender' => null]);
            linkUp(LinkType::ParentOf, $parent, $at);
            linkUp(LinkType::ParentOf, $parent, $next);
        }
        $at = $next;
    }

    return (new Kinship(FamilyTree::open($page, null), $me, $set))->name($at);
}

it('has a word for every relation of the first set', function (string $path, string $word) {
    expect(called($path))->toBe($word);
})->with([
    ['father', 'বাবা'], ['mother', 'মা'], ['parent', 'বাবা বা মা'], ['sibling', 'ভাই বা বোন'], ['child', 'সন্তান'], ['spouse', 'স্বামী বা স্ত্রী'],
    ['father.father', 'দাদা'], ['father.mother', 'দাদি'], ['mother.father', 'নানা'], ['mother.mother', 'নানি'],
    ['father.father.father', 'পরদাদা'], ['mother.father.mother', 'পরনানি'],
    ['son.daughter', 'নাতনি'], ['brother', 'ভাই'], ['sister', 'বোন'],
    ['father.brother', 'চাচা'], ['father.sister', 'ফুফু'], ['mother.brother', 'মামা'], ['mother.sister', 'খালা'],
    ['father.brother.wife', 'চাচি'], ['father.sister.husband', 'ফুফা'], ['mother.brother.wife', 'মামি'], ['mother.sister.husband', 'খালু'],
    ['father.sister.daughter', 'ফুফাতো বোন'], ['mother.brother.son', 'মামাতো ভাই'],
    ['brother.son', 'ভাতিজা'], ['sister.daughter', 'ভাগ্নি'],
    ['wife.father', 'শ্বশুর'], ['husband.mother', 'শাশুড়ি'], ['son.wife', 'পুত্রবধূ'], ['daughter.husband', 'জামাই'],
]);

it('has the words of the second set', function (string $path, string $word) {
    expect(called($path, KinWords::Thakurda))->toBe($word);
})->with([
    ['father.father', 'ঠাকুরদা'], ['mother.father', 'দাদু'], ['father.brother', 'কাকা'], ['father.sister', 'পিসি'], ['mother.sister', 'মাসি'],
    ['mother.sister.son', 'মাসতুতো ভাই'], ['brother.daughter', 'ভাইঝি'], ['mother.brother', 'মামা'],
    // No word of its own in this set: put together, never borrowed from the other.
    ['father.father.father', 'ঠাকুরদার বাবা'],
]);

it('puts one more step together, and says only relative beyond that', function (string $path, string $word) {
    expect(called($path))->toBe($word);
})->with([
    ['father.father.sister', 'দাদার বোন'], ['father.father.brother', 'দাদার ভাই'], ['wife.brother', 'স্ত্রীর ভাই'],
    ['father.mother.father', 'দাদির বাবা'], ['son.son.son', 'নাতির ছেলে'], ['brother.child', 'ভাইয়ের সন্তান'],
    ['father.sibling', 'বাবার ভাই বা বোন'], ['daughter.husband.father', 'জামাইয়ের বাবা'],
    ['father.father.brother.son', 'আত্মীয়'], ['parent.father.brother', 'আত্মীয়'],
]);

it('takes the nearest relation when there are two', function () {
    // Cousins who married: she is his wife first, then his uncle's daughter.
    $page = Memorial::factory()->create();
    $me = Person::ofPage($page);
    [$grandfather, $father, $uncle] = [relativeOn($page), relativeOn($page), relativeOn($page)];
    $wife = relativeOn($page, ['gender' => Gender::Female]);
    linkUp(LinkType::ParentOf, $grandfather, $father);
    linkUp(LinkType::ParentOf, $grandfather, $uncle);
    linkUp(LinkType::ParentOf, $father, $me);
    linkUp(LinkType::ParentOf, $uncle, $wife);
    linkUp(LinkType::SpouseOf, $me, $wife);

    $kin = new Kinship(FamilyTree::open($page, null), $me);
    expect($kin->name($wife))->toBe('স্ত্রী')
        ->and($kin->name($uncle))->toBe('চাচা')
        ->and($kin->name($me))->toBeNull();
});

it('speaks English, with one set of words', function () {
    app()->setLocale('en');

    expect(called('father.sister.son', KinWords::Thakurda))->toBe('cousin')
        ->and(called('father.father.sister'))->toBe("grandfather's sister");
});

it('has every key of the Bangla sets in both, and in English', function () {
    $bn = require lang_path('bn/kinship.php');
    $en = require lang_path('en/kinship.php');
    $extra = ['father.father.father', 'father.father.mother', 'mother.father.father', 'mother.father.mother'];

    expect(array_values(array_diff(array_keys($bn['dada']), array_keys($bn['thakurda']))))->toBe($extra)
        ->and(array_diff(array_keys($bn['thakurda']), array_keys($bn['dada'])))->toBe([])
        ->and(array_diff(array_keys($bn['dada'] + $bn['words']), array_keys($en['words'])))->toBe([]);
});
```

- [ ] **Step 2: See it fail**

Run: `php artisan test --compact --filter=KinshipTest`
Expected: FAIL, class "App\Support\Kinship" not found.

- [ ] **Step 3: Write the words**

Create `lang/bn/kinship.php`:

```php
<?php

/*
| Relation words. "words" are the same for every family; "dada" and "thakurda" are the two sets
| a family chooses between by example. A key is the path from one person to the other.
*/
return [
    'relative' => 'আত্মীয়',
    'of' => ':of :word',
    'you' => 'আপনি',
    'middle' => 'এই পাতার মানুষ',
    'words' => [
        'father' => 'বাবা', 'mother' => 'মা', 'parent' => 'বাবা বা মা',
        'brother' => 'ভাই', 'sister' => 'বোন', 'sibling' => 'ভাই বা বোন',
        'son' => 'ছেলে', 'daughter' => 'মেয়ে', 'child' => 'সন্তান',
        'husband' => 'স্বামী', 'wife' => 'স্ত্রী', 'spouse' => 'স্বামী বা স্ত্রী',

        'son.son' => 'নাতি', 'daughter.son' => 'নাতি', 'child.son' => 'নাতি',
        'son.daughter' => 'নাতনি', 'daughter.daughter' => 'নাতনি', 'child.daughter' => 'নাতনি',
        'son.child' => 'নাতি বা নাতনি', 'daughter.child' => 'নাতি বা নাতনি', 'child.child' => 'নাতি বা নাতনি',

        'mother.brother' => 'মামা', 'mother.brother.wife' => 'মামি',
        'mother.brother.son' => 'মামাতো ভাই', 'mother.brother.daughter' => 'মামাতো বোন', 'mother.brother.child' => 'মামাতো ভাই বা বোন',

        'husband.father' => 'শ্বশুর', 'wife.father' => 'শ্বশুর', 'spouse.father' => 'শ্বশুর',
        'husband.mother' => 'শাশুড়ি', 'wife.mother' => 'শাশুড়ি', 'spouse.mother' => 'শাশুড়ি',
        'son.wife' => 'পুত্রবধূ', 'daughter.husband' => 'জামাই',
    ],
    'dada' => [
        'father.father' => 'দাদা', 'father.mother' => 'দাদি', 'mother.father' => 'নানা', 'mother.mother' => 'নানি',
        'father.father.father' => 'পরদাদা', 'father.father.mother' => 'পরদাদি',
        'mother.father.father' => 'পরনানা', 'mother.father.mother' => 'পরনানি',
        'father.brother' => 'চাচা', 'father.brother.wife' => 'চাচি',
        'father.sister' => 'ফুফু', 'father.sister.husband' => 'ফুফা',
        'mother.sister' => 'খালা', 'mother.sister.husband' => 'খালু',
        'father.brother.son' => 'চাচাতো ভাই', 'father.brother.daughter' => 'চাচাতো বোন', 'father.brother.child' => 'চাচাতো ভাই বা বোন',
        'father.sister.son' => 'ফুফাতো ভাই', 'father.sister.daughter' => 'ফুফাতো বোন', 'father.sister.child' => 'ফুফাতো ভাই বা বোন',
        'mother.sister.son' => 'খালাতো ভাই', 'mother.sister.daughter' => 'খালাতো বোন', 'mother.sister.child' => 'খালাতো ভাই বা বোন',
        'brother.son' => 'ভাতিজা', 'brother.daughter' => 'ভাতিজি',
        'sister.son' => 'ভাগ্নে', 'sister.daughter' => 'ভাগ্নি',
        'brother.wife' => 'ভাবি', 'sister.husband' => 'দুলাভাই',
    ],
    'thakurda' => [
        'father.father' => 'ঠাকুরদা', 'father.mother' => 'ঠাকুমা', 'mother.father' => 'দাদু', 'mother.mother' => 'দিদিমা',
        'father.brother' => 'কাকা', 'father.brother.wife' => 'কাকিমা',
        'father.sister' => 'পিসি', 'father.sister.husband' => 'পিসেমশাই',
        'mother.sister' => 'মাসি', 'mother.sister.husband' => 'মেসোমশাই',
        'father.brother.son' => 'কাকাতো ভাই', 'father.brother.daughter' => 'কাকাতো বোন', 'father.brother.child' => 'কাকাতো ভাই বা বোন',
        'father.sister.son' => 'পিসতুতো ভাই', 'father.sister.daughter' => 'পিসতুতো বোন', 'father.sister.child' => 'পিসতুতো ভাই বা বোন',
        'mother.sister.son' => 'মাসতুতো ভাই', 'mother.sister.daughter' => 'মাসতুতো বোন', 'mother.sister.child' => 'মাসতুতো ভাই বা বোন',
        'brother.son' => 'ভাইপো', 'brother.daughter' => 'ভাইঝি',
        'sister.son' => 'বোনপো', 'sister.daughter' => 'বোনঝি',
        'brother.wife' => 'বউদি', 'sister.husband' => 'জামাইবাবু',
    ],
];
```

Create `lang/en/kinship.php`:

```php
<?php

/* English has one set of words; "dada" and "thakurda" stay empty. The keys are as in lang/bn/kinship.php. */
$cousins = [];
foreach (['father.brother', 'father.sister', 'mother.brother', 'mother.sister'] as $line) {
    foreach (['son', 'daughter', 'child'] as $child) {
        $cousins["$line.$child"] = 'cousin';
    }
}
$grandchildren = [];
foreach (['son', 'daughter', 'child'] as $line) {
    $grandchildren += ["$line.son" => 'grandson', "$line.daughter" => 'granddaughter', "$line.child" => 'grandchild'];
}

return [
    'relative' => 'relative',
    'of' => ':of :word',
    'you' => 'You',
    'middle' => 'The person of this page',
    'words' => [
        'father' => 'father', 'mother' => 'mother', 'parent' => 'parent',
        'brother' => 'brother', 'sister' => 'sister', 'sibling' => 'brother or sister',
        'son' => 'son', 'daughter' => 'daughter', 'child' => 'child',
        'husband' => 'husband', 'wife' => 'wife', 'spouse' => 'spouse',
        'father.father' => 'grandfather', 'father.mother' => 'grandmother', 'mother.father' => 'grandfather', 'mother.mother' => 'grandmother',
        'father.father.father' => 'great-grandfather', 'father.father.mother' => 'great-grandmother',
        'mother.father.father' => 'great-grandfather', 'mother.father.mother' => 'great-grandmother',
        'father.brother' => 'uncle', 'father.brother.wife' => 'aunt', 'father.sister' => 'aunt', 'father.sister.husband' => 'uncle',
        'mother.brother' => 'uncle', 'mother.brother.wife' => 'aunt', 'mother.sister' => 'aunt', 'mother.sister.husband' => 'uncle',
        'brother.son' => 'nephew', 'sister.son' => 'nephew', 'brother.daughter' => 'niece', 'sister.daughter' => 'niece',
        'brother.wife' => 'sister-in-law', 'sister.husband' => 'brother-in-law',
        'husband.father' => 'father-in-law', 'wife.father' => 'father-in-law', 'spouse.father' => 'father-in-law',
        'husband.mother' => 'mother-in-law', 'wife.mother' => 'mother-in-law', 'spouse.mother' => 'mother-in-law',
        'son.wife' => 'daughter-in-law', 'daughter.husband' => 'son-in-law',
        ...$cousins,
        ...$grandchildren,
    ],
    'dada' => [],
    'thakurda' => [],
];
```


- [ ] **Step 4: Write the class**

Create `app/Support/Kinship.php`:

```php
<?php

namespace App\Support;

use App\Enums\Gender;
use App\Enums\KinWords;
use App\Models\Person;

/**
 * What one person calls each of the others: দাদা, ফুফাতো বোন. The shortest path through the tree
 * becomes a key such as "father.brother"; lang/{locale}/kinship.php has the words. One step
 * past a known word is put together (দাদার বোন); anything further is আত্মীয়. It never guesses.
 */
class Kinship
{
    /** @var array<int, list<string>> the steps from the person in the middle to each other one */
    private array $steps = [];

    /** @var array<string, string> */
    private array $words;

    public function __construct(FamilyTree $tree, Person $from, KinWords $set = KinWords::Dada)
    {
        /** @var array<string, string> $common */
        $common = __('kinship.words');
        // An empty set (English) comes back as its key.
        $own = __('kinship.'.$set->value);
        $this->words = [...$common, ...(is_array($own) ? $own : [])];
        $this->walk($tree, $from);
    }

    /** What $from calls this person; null for $from. */
    public function name(Person $person): ?string
    {
        $steps = $this->steps[$person->id] ?? null;
        if ($steps === []) {
            return null;
        }

        return ($steps === null ? null : $this->word($steps) ?? $this->joined($steps)) ?? __('kinship.relative');
    }

    /** Breadth first, blood before marriage, so the nearest relation wins. */
    private function walk(FamilyTree $tree, Person $from): void
    {
        $this->steps = [$from->id => []];
        $queue = [$from];
        while ($queue !== []) {
            $person = array_shift($queue);
            $steps = $this->steps[$person->id];
            foreach ([
                ['parentsOf', 'father', 'mother', 'parent'],
                ['siblingsOf', 'brother', 'sister', 'sibling'],
                ['childrenOf', 'son', 'daughter', 'child'],
                ['spousesOf', 'husband', 'wife', 'spouse'],
            ] as [$way, $male, $female, $unknown]) {
                foreach ($tree->{$way}($person) as $next) {
                    if (! isset($this->steps[$next->id])) {
                        $this->steps[$next->id] = [...$steps, match ($next->gender) {
                            Gender::Male => $male, Gender::Female => $female, null => $unknown,
                        }];
                        $queue[] = $next;
                    }
                }
            }
        }
    }

    /** @param list<string> $steps */
    private function word(array $steps): ?string
    {
        return $this->words[implode('.', $steps)] ?? null;
    }

    /**
     * A known word and one step more.
     *
     * @param  list<string>  $steps
     */
    private function joined(array $steps): ?string
    {
        $last = $this->word(array_slice($steps, -1));
        $before = $this->word(array_slice($steps, 0, -1));

        return $last === null || $before === null ? null : __('kinship.of', ['of' => self::possessive($before), 'word' => $last]);
    }

    /** দাদার, বোনের, ভাইয়ের; in English grandfather's. */
    public static function possessive(string $word): string
    {
        if (app()->getLocale() !== 'bn') {
            return $word."'s";
        }

        return $word.match (true) {
            preg_match('/[ইঈউঊওঔ]$/u', $word) === 1 => 'য়ের',
            preg_match('/[\x{0995}-\x{09B9}\x{09BC}\x{09CE}\x{09DC}-\x{09DF}\x{0982}]$/u', $word) === 1 => 'ের',
            default => 'র',
        };
    }
}
```

- [ ] **Step 5: See it pass, check everything**

Run at the same time:

```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact --parallel --processes=3
vendor/bin/phpstan analyse
```

Expected: all pass, 0 errors.

- [ ] **Step 6: Commit, tick the task in `.scratch/roadmap.md`, report and stop**

```bash
git add -A
git commit -m "feat: relation names for the family tree" -m "Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>"
```

---

### Task 5: Adding a relative

**Files:**
- Create: `app/Actions/AddRelative.php`, `app/Enums/Relation.php`, `app/Support/PersonFacts.php`
- Modify: `lang/bn/tree.php`, `lang/en/tree.php`
- Test: `tests/Feature/AddRelativeTest.php`

**Interfaces:**
- Consumes: `LinkPeople::handle()`, `FamilyTree`, `Person::MAX_PER_PAGE`.
- Produces: `Relation::{Father,Mother,Spouse,Son,Daughter,Brother,Sister}` with `isParent()`, `isChild()`, `gender(?Gender)`, `label(?Gender)`
- Produces: `AddRelative::handle(FamilyTree $tree, Memorial $home, Person $to, Relation $relation, Person|array $who, User $by, ?Person $otherParent = null, bool $married = false): Person`
- Produces: `PersonFacts::from(Request): array`, the checked name, gender, living state and years

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/AddRelativeTest.php`:

```php
<?php

use App\Actions\AddRelative;
use App\Enums\Gender;
use App\Enums\LinkType;
use App\Enums\Relation;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use Illuminate\Validation\ValidationException;

/** Add someone as the owner of the page. */
function addTo(Memorial $page, Person $to, Relation $relation, Person|string $who = 'নতুন', ?Person $otherParent = null, bool $married = false): Person
{
    $owner = $page->owner ?? User::factory()->create();

    return app(AddRelative::class)->handle(FamilyTree::open($page, $owner), $page, $to->refresh(), $relation,
        is_string($who) ? ['name_bn' => $who, 'is_living' => false] : $who, $owner, $otherParent, $married);
}

/** @return list<string> "parent_of 1 2" for each link, with people numbered as added */
function linksNow(): array
{
    $number = array_flip(Person::query()->orderBy('id')->pluck('id')->all());

    return FamilyLink::query()->orderBy('id')->get()
        ->map(fn (FamilyLink $link) => $link->type->value.' '.$number[$link->from_person_id].' '.$number[$link->to_person_id])->values()->all();
}

it('adds a father, then his father, as far back as the family knows', function () {
    $page = familyPage();
    $root = Person::ofPage($page);

    $father = addTo($page, $root, Relation::Father);
    addTo($page, $father, Relation::Father);

    expect(linksNow())->toBe(['parent_of 1 0', 'parent_of 2 1'])
        ->and($father->gender)->toBe(Gender::Male)
        ->and($father->added_by)->toBe($page->owner_id)
        ->and($father->home_memorial_id)->toBe($page->id);
});

it('makes the second parent the spouse of the first only when the family says so', function (bool $married, array $links) {
    $page = familyPage();
    $root = Person::ofPage($page);
    addTo($page, $root, Relation::Father);

    addTo($page, $root, Relation::Mother, married: $married);

    expect(linksNow())->toBe($links);
})->with([
    [true, ['parent_of 1 0', 'parent_of 2 0', 'spouse_of 1 2']],
    [false, ['parent_of 1 0', 'parent_of 2 0']],
]);

it('gives a child both parents, and a brother the same parents', function () {
    $page = familyPage();
    $root = Person::ofPage($page);
    $root->update(['gender' => Gender::Male]);
    $wife = addTo($page, $root, Relation::Spouse);

    $son = addTo($page, $root, Relation::Son, otherParent: $wife);
    addTo($page, $son, Relation::Sister);

    expect($wife->gender)->toBe(Gender::Female)
        ->and(linksNow())->toBe(['spouse_of 0 1', 'parent_of 0 2', 'parent_of 1 2', 'parent_of 0 3', 'parent_of 1 3']);
});

it('adds nobody when a rule says no', function (Relation $relation, string $why, Closure $before) {
    $page = familyPage();
    $root = Person::ofPage($page);
    $before($page, $root);
    [$people, $links] = [Person::query()->count(), FamilyLink::query()->count()];

    expect(fn () => addTo($page, $root, $relation))->toThrow(ValidationException::class, __('tree.errors.'.$why))
        ->and(Person::query()->count())->toBe($people)
        ->and(FamilyLink::query()->count())->toBe($links);
})->with([
    'a second father' => [Relation::Father, 'has_father', fn (Memorial $page, Person $root) => addTo($page, $root, Relation::Father)],
    'a second mother' => [Relation::Mother, 'has_mother', fn (Memorial $page, Person $root) => addTo($page, $root, Relation::Mother)],
    'a brother with no parent known' => [Relation::Brother, 'parent_first', fn () => null],
    'a third parent' => [Relation::Father, 'two_parents', function (Memorial $page, Person $root) {
        linkUp(LinkType::ParentOf, relativeOn($page, ['gender' => null]), $root);
        linkUp(LinkType::ParentOf, relativeOn($page, ['gender' => null]), $root);
    }],
    'more than 500 people' => [Relation::Son, 'full', fn (Memorial $page) => Person::factory()->count(499)->create(['home_memorial_id' => $page->id])],
]);

it('joins the person of another page the same owner looks after, without a new name', function () {
    $page = familyPage();
    $root = Person::ofPage($page);
    $other = Person::ofPage(familyPage(['owner_id' => $page->owner_id]));

    addTo($page, $root, Relation::Mother, $other);

    expect(Person::query()->count())->toBe(2)
        ->and($other->refresh()->gender)->toBe(Gender::Female)
        ->and(linksNow())->toBe(['parent_of 1 0']);
});
```

- [ ] **Step 2: See it fail**

Run: `php artisan test --compact --filter=AddRelativeTest`
Expected: FAIL, class "App\Enums\Relation" not found.

- [ ] **Step 3: Write the relation, the action, the form check and the words**

Create `app/Actions/AddRelative.php`:

```php
<?php

namespace App\Actions;

use App\Enums\LinkType;
use App\Enums\Relation;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Put someone next to a person already in the tree: a new name, or the person of another page.
 * All or nothing: when a rule refuses one link, nobody is added. The caller checks who may.
 */
class AddRelative
{
    public function __construct(private LinkPeople $link) {}

    /**
     * @param  Memorial  $home  the page a new name belongs to
     * @param  Person|array<string, mixed>  $who
     * @param  Person|null  $otherParent  of a son or daughter
     * @param  bool  $married  a new father or mother is also the spouse of the parent already there
     */
    public function handle(FamilyTree $tree, Memorial $home, Person $to, Relation $relation, Person|array $who, User $by, ?Person $otherParent = null, bool $married = false): Person
    {
        return DB::transaction(function () use ($tree, $home, $to, $relation, $who, $by, $otherParent, $married): Person {
            Memorial::query()->lockForUpdate()->findOrFail($home->id);
            $this->checkParents($to, $relation);
            if ($relation->isParent() === false && ! $relation->isChild() && $relation !== Relation::Spouse && $tree->parentsOf($to)->isEmpty()) {
                $this->refuse('parent_first');
            }

            $person = $this->person($home, $who, $relation, $to, $by);

            match (true) {
                $relation->isParent() => $this->link->handle(LinkType::ParentOf, $person, $to, $by),
                $relation->isChild() => $this->link->handle(LinkType::ParentOf, $to, $person, $by),
                $relation === Relation::Spouse => $this->link->handle(LinkType::SpouseOf, $to, $person, $by),
                default => $tree->parentsOf($to)->each(fn (Person $parent) => $this->link->handle(LinkType::ParentOf, $parent, $person, $by)),
            };
            if ($relation->isChild() && $otherParent !== null) {
                $this->link->handle(LinkType::ParentOf, $otherParent, $person, $by);
            }
            if ($relation->isParent() && $married) {
                $tree->parentsOf($to)->each(fn (Person $parent) => $this->link->handle(LinkType::SpouseOf, $parent, $person, $by));
            }

            return $person;
        });
    }

    /** Read again under the lock: a second tap must not add a second father. */
    private function checkParents(Person $to, Relation $relation): void
    {
        if (! $relation->isParent()) {
            return;
        }
        $parents = Person::query()->whereIn('id', FamilyLink::query()->where('type', LinkType::ParentOf)
            ->where('to_person_id', $to->id)->select('from_person_id'))->get();
        if ($parents->contains(fn (Person $parent): bool => $parent->gender === $relation->gender(null))) {
            $this->refuse($relation === Relation::Father ? 'has_father' : 'has_mother');
        }
    }

    /** @param Person|array<string, mixed> $who */
    private function person(Memorial $home, Person|array $who, Relation $relation, Person $to, User $by): Person
    {
        $gender = $relation->gender($to->gender);
        if ($who instanceof Person) {
            if ($who->gender === null && $gender !== null) {
                $who->update(['gender' => $gender]);
            }

            return $who;
        }

        if ($home->people()->count() >= Person::MAX_PER_PAGE) {
            $this->refuse('full');
        }

        return $home->people()->create([...$who, 'gender' => $gender, 'added_by' => $by->id]);
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['relation' => __('tree.errors.'.$why)]);
    }
}
```

Create `app/Enums/Relation.php`:

```php
<?php

namespace App\Enums;

/** What the form offers: who the new person is to the one already in the tree. */
enum Relation: string
{
    case Father = 'father';
    case Mother = 'mother';
    case Spouse = 'spouse';
    case Son = 'son';
    case Daughter = 'daughter';
    case Brother = 'brother';
    case Sister = 'sister';

    public function isParent(): bool
    {
        return $this === self::Father || $this === self::Mother;
    }

    public function isChild(): bool
    {
        return $this === self::Son || $this === self::Daughter;
    }

    /** What the word itself says; a spouse's is the other one, when the person's own is known. */
    public function gender(?Gender $of): ?Gender
    {
        return match ($this) {
            self::Father, self::Son, self::Brother => Gender::Male,
            self::Mother, self::Daughter, self::Sister => Gender::Female,
            self::Spouse => match ($of) {
                Gender::Male => Gender::Female, Gender::Female => Gender::Male, null => null
            },
        };
    }

    /** The word on the button: স্ত্রী for a man, স্বামী for a woman. */
    public function label(?Gender $of): string
    {
        return __('tree.relations.'.($this === self::Spouse ? match ($of) {
            Gender::Male => 'wife', Gender::Female => 'husband', null => 'spouse'
        } : $this->value));
    }
}
```

Create `app/Support/PersonFacts.php`:

```php
<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The few things a family writes about someone in the tree. Only the name and living or not are needed. */
class PersonFacts
{
    /**
     * Read and check them from a form, with years in either digits.
     *
     * @return array{name_bn: string, name_en: string|null, is_living: bool, birth_year: int|null, birth_about: bool, death_year: int|null, death_about: bool}
     */
    public static function from(Request $request): array
    {
        /** @var array{name_bn: string, name_en?: string|null, living: string} $typed */
        $typed = $request->validate([
            'name_bn' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'living' => ['required', 'in:yes,no'],
        ], [
            'name_bn.required' => __('tree.errors.name'),
            '*.max' => __('admin.memorial.too_long'),
            'living.*' => __('tree.errors.living'),
        ]);

        $living = $typed['living'] === 'yes';
        $birth = self::year($request, 'birth_year');
        // A death year typed before "living" was chosen is not kept.
        $death = $living ? null : self::year($request, 'death_year');
        if ($birth !== null && $death !== null && $death < $birth) {
            throw ValidationException::withMessages(['death_year' => __('admin.memorial.death_before_birth')]);
        }

        return [
            'name_bn' => trim($typed['name_bn']),
            'name_en' => filled($typed['name_en'] ?? null) ? trim((string) $typed['name_en']) : null,
            'is_living' => $living,
            'birth_year' => $birth,
            'birth_about' => $birth !== null && $request->boolean('birth_about'),
            'death_year' => $death,
            'death_about' => $death !== null && $request->boolean('death_about'),
        ];
    }

    private static function year(Request $request, string $field): ?int
    {
        $value = $request->input($field);
        $value = is_string($value) ? trim(Numerals::toWestern($value)) : '';
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{4}$/', $value) !== 1 || (int) $value < 1700 || (int) $value > now()->year) {
            throw ValidationException::withMessages([$field => __('tree.errors.year')]);
        }

        return (int) $value;
    }
}
```

Change `lang/bn/tree.php`:

```diff
@@ -8,4 +8,16 @@
         'parent_younger' => 'বাবা বা মায়ের জন্মের বছর সন্তানের পরে হতে পারে না।',
         'other_page' => 'দুটি পাতার দায়িত্ব একজনের কাছে থাকলেই শুধু তাঁদের যুক্ত করা যায়।',
+        'has_father' => 'তাঁর বাবা গাছে আছেন।',
+        'has_mother' => 'তাঁর মা গাছে আছেন।',
+        'parent_first' => 'ভাই বা বোন যোগ করতে আগে তাঁর বাবা বা মাকে যোগ করুন।',
+        'full' => 'একটি পাতায় ৫০০ জন পর্যন্ত রাখা যায়।',
+        'name' => 'নামটি লিখুন।',
+        'living' => 'তিনি জীবিত না প্রয়াত, বেছে নিন।',
+        'year' => 'চার সংখ্যার একটি সাল লিখুন, যেমন ১৯৬৫।',
+        'relation' => 'তিনি কে হন, বেছে নিন।',
+    ],
+    'relations' => [
+        'father' => 'বাবা', 'mother' => 'মা', 'wife' => 'স্ত্রী', 'husband' => 'স্বামী', 'spouse' => 'স্বামী বা স্ত্রী',
+        'son' => 'ছেলে', 'daughter' => 'মেয়ে', 'brother' => 'ভাই', 'sister' => 'বোন',
     ],
 ];
```

Change `lang/en/tree.php`:

```diff
@@ -8,4 +8,16 @@
         'parent_younger' => 'A parent cannot be born after their child.',
         'other_page' => 'People on two pages can be joined only when one person looks after both.',
+        'has_father' => 'Their father is already in the tree.',
+        'has_mother' => 'Their mother is already in the tree.',
+        'parent_first' => 'To add a brother or sister, add a parent first.',
+        'full' => 'One page can hold up to 500 people.',
+        'name' => 'Write the name.',
+        'living' => 'Choose living or passed away.',
+        'year' => 'Write a four-digit year, such as 1965.',
+        'relation' => 'Choose who they are.',
+    ],
+    'relations' => [
+        'father' => 'Father', 'mother' => 'Mother', 'wife' => 'Wife', 'husband' => 'Husband', 'spouse' => 'Husband or wife',
+        'son' => 'Son', 'daughter' => 'Daughter', 'brother' => 'Brother', 'sister' => 'Sister',
     ],
 ];
```

- [ ] **Step 4: See it pass, check everything**

Run at the same time:

```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact --parallel --processes=3
vendor/bin/phpstan analyse
```

Expected: all pass, 0 errors.

- [ ] **Step 5: Commit, tick the task in `.scratch/roadmap.md`, report and stop**

```bash
git add -A
git commit -m "feat: add a relative in one step" -m "Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>"
```

---

### Task 6: Close family, first time, and the add form

**Files:**
- Create: `app/Http/Controllers/FamilyTreeController.php`, `app/Http/Middleware/FamilyTreeOn.php`, `resources/views/components/tree/badge.blade.php`, `resources/views/components/tree/person.blade.php`, `resources/views/components/tree/place.blade.php`, `resources/views/tree/add.blade.php`, `resources/views/tree/facts.blade.php`, `resources/views/tree/show.blade.php`
- Modify: `app/Support/FamilyTree.php`, `lang/bn/tree.php`, `lang/en/tree.php`, `resources/css/scene.css`, `resources/views/components/scene/frame.blade.php`, `routes/web.php`
- Test: `tests/Feature/FamilyPageTest.php`

**Interfaces:**
- Consumes: `FamilyTree`, `Kinship`, `AddRelative`, `PersonFacts`, `growTree`.
- Produces: routes `memorials.family`, `.add`, `.store`, `.side`, `kin-words`; middleware `FamilyTreeOn`
- Produces: `FamilyTree::url(string $route, array $query = []): string`, `pageUrl(Person): ?string`, `key(): array`, `labels(Person $middle): array<int, string>`
- Produces: `<x-tree.badge>`, `<x-tree.person>`, `<x-tree.place>`; view `tree.facts` (the shared fields)

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/FamilyPageTest.php`:

```php
<?php

use App\Enums\Gender;
use App\Enums\LinkType;
use App\Enums\Visibility;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(fn () => config()->set('features.family_tree', true));

/** A public page of আব্দুল মালেক with a living son, কামাল, and a son who has passed away, হাসান. */
function malek(): Memorial
{
    $page = Memorial::factory()->create(['owner_id' => User::factory()->create()->id, 'name_bn' => 'আব্দুল মালেক']);
    $root = Person::ofPage($page);
    linkUp(LinkType::ParentOf, $root, relativeOn($page, ['name_bn' => 'কামাল হোসেন', 'is_living' => true]));
    linkUp(LinkType::ParentOf, $root, relativeOn($page, ['name_bn' => 'হাসান মাহমুদ', 'birth_year' => 1968]));

    return $page;
}

function personNamed(string $name): Person
{
    return Person::query()->where('name_bn', $name)->firstOrFail();
}

/** The owner of the page. */
function ownerOf(Memorial $page): User
{
    return $page->owner ?? throw new RuntimeException('The page has no owner.');
}

it('does not exist while the switch is off', function () {
    config()->set('features.family_tree', false);
    $page = malek();

    actingAs(ownerOf($page))->get(route('memorials.family', $page))->assertNotFound();
    actingAs(ownerOf($page))->get(route('memorials.family.add', $page))->assertNotFound();
    actingAs(ownerOf($page))->post(route('memorials.family.store', $page))->assertNotFound();
    actingAs(ownerOf($page))->post(route('kin-words'), ['kin_words' => 'dada'])->assertNotFound();
});

it('never puts a living person in what a stranger is sent', function () {
    $page = malek();

    get(route('memorials.family', $page))->assertOk()
        ->assertSee('হাসান মাহমুদ')->assertSee('১৯৬৮')->assertSee('noindex', false)
        ->assertDontSee('কামাল')->assertDontSee(personNamed('কামাল হোসেন')->slug)
        ->assertDontSee(__('tree.add'));
    get(route('memorials.family', [$page, 'person' => personNamed('কামাল হোসেন')->slug]))->assertNotFound();
});

it('shows the family everyone, and offers to add', function () {
    $page = malek();

    actingAs(memberOf($page))->get(route('memorials.family', $page))->assertOk()
        ->assertSee('কামাল হোসেন')->assertSee(__('tree.add'))->assertSee(__('tree.not_legal'));
});

it('is not found for a page the visitor may not open, and opens with the link\'s key', function () {
    $page = malek();
    $page->update(['visibility' => Visibility::Link]);

    get(route('memorials.family', $page))->assertNotFound();
    get(route('memorials.family', [$page, 'key' => $page->link_token]))->assertOk()
        ->assertSee(e(route('memorials.family', [$page, 'person' => personNamed('হাসান মাহমুদ')->slug, 'key' => $page->link_token])), false);
});

it('is not found for a visitor when there is nobody they may see', function () {
    $page = malek();
    personNamed('হাসান মাহমুদ')->delete();

    get(route('memorials.family', $page))->assertNotFound();
});

it('starts with the person alone and empty places, for the family only', function () {
    $page = familyPage();

    actingAs(ownerOf($page))->get(route('memorials.family', $page))->assertOk()
        ->assertSee(__('tree.first_note'))
        ->assertSee(e(route('memorials.family.add', [$page, 'to' => Person::query()->firstOrFail()->slug, 'as' => 'father'])), false);
    expect(Person::query()->count())->toBe(1);
});

it('puts the person who was tapped in the middle', function () {
    $page = malek();

    get(route('memorials.family', [$page, 'person' => personNamed('হাসান মাহমুদ')->slug]))->assertOk()
        ->assertSee('হাসান মাহমুদের পরিবার')
        ->assertSeeInOrder(['আব্দুল মালেক', 'বাবা বা মা', 'হাসান মাহমুদ']);
});

it('adds a grandfather\'s father from the grandfather', function () {
    $page = malek();
    actingAs(ownerOf($page))->post(route('memorials.family.store', $page), [
        'to' => Person::ofPage($page)->slug, 'relation' => 'father', 'name_bn' => ' রহিম উদ্দিন ', 'living' => 'no', 'birth_year' => '১৮৯৮', 'birth_about' => '1',
    ])->assertRedirect(route('memorials.family', [$page, 'person' => Person::ofPage($page)->slug]));

    $rahim = personNamed('রহিম উদ্দিন');
    expect([$rahim->birth_year, $rahim->birth_about, $rahim->is_living, $rahim->gender])->toBe([1898, true, false, Gender::Male]);

    actingAs(ownerOf($page))->post(route('memorials.family.store', $page), [
        'to' => $rahim->slug, 'relation' => 'father', 'name_bn' => 'করিম উদ্দিন', 'living' => 'no',
    ])->assertSessionHasNoErrors();
    expect(FamilyLink::query()->where('to_person_id', $rahim->id)->value('from_person_id'))->toBe(personNamed('করিম উদ্দিন')->id);
});

it('asks for a name, a relation, and living or not, and keeps what was typed', function () {
    $page = malek();
    $send = fn (array $form) => actingAs(ownerOf($page))->from(route('memorials.family.add', $page))->post(route('memorials.family.store', $page), $form);

    $send(['name_bn' => 'শিরিন', 'living' => 'yes'])->assertSessionHasErrors(['relation' => __('tree.errors.relation')])->assertSessionHasInput('name_bn', 'শিরিন');
    $send(['relation' => 'daughter', 'living' => 'yes'])->assertSessionHasErrors(['name_bn' => __('tree.errors.name')]);
    $send(['relation' => 'daughter', 'name_bn' => 'শিরিন'])->assertSessionHasErrors(['living' => __('tree.errors.living')]);
    $send(['relation' => 'daughter', 'name_bn' => 'শিরিন', 'living' => 'yes', 'birth_year' => '65'])->assertSessionHasErrors(['birth_year' => __('tree.errors.year')]);
    expect(Person::query()->where('name_bn', 'শিরিন')->exists())->toBeFalse();

    // A death year of someone living is not kept.
    $send(['relation' => 'daughter', 'name_bn' => 'শিরিন', 'living' => 'yes', 'death_year' => '2019'])->assertSessionHasNoErrors();
    expect(personNamed('শিরিন')->death_year)->toBeNull();
});

it('lets nobody outside the family add', function () {
    $page = malek();
    $form = ['relation' => 'son', 'name_bn' => 'অচেনা', 'living' => 'no'];

    post(route('memorials.family.store', $page), $form)->assertRedirect(route('login'));
    foreach ([User::factory()->create(), User::factory()->create(['is_admin' => true]), memberOf($page, ['status' => 'pending'])] as $user) {
        actingAs($user)->get(route('memorials.family.add', $page))->assertNotFound();
        actingAs($user)->post(route('memorials.family.store', $page), $form)->assertNotFound();
    }
    expect(Person::query()->where('name_bn', 'অচেনা')->exists())->toBeFalse();
});

it('offers only what is possible', function () {
    $page = familyPage();
    $root = Person::ofPage($page);
    $form = fn () => actingAs(ownerOf($page))->get(route('memorials.family.add', $page))->assertOk();

    $form()->assertSee('id="is-father"', false)->assertDontSee('id="is-brother"', false)->assertSee(__('tree.errors.parent_first'));
    linkUp(LinkType::ParentOf, relativeOn($page), $root);
    $form()->assertDontSee('id="is-father"', false)->assertSee('id="is-mother"', false)->assertSee('id="is-brother"', false)->assertSee('name="married"', false);
});

it('joins another page only when the owner looks after both', function () {
    $page = familyPage();
    $mine = familyPage(['owner_id' => $page->owner_id, 'name_bn' => 'আমার নানা']);
    $theirs = familyPage(['name_bn' => 'অন্যের পাতা']);
    $form = ['to' => Person::ofPage($page)->slug, 'relation' => 'father'];

    actingAs(ownerOf($page))->get(route('memorials.family.add', $page))->assertSee('আমার নানা')->assertDontSee('অন্যের পাতা');
    actingAs(memberOf($page))->get(route('memorials.family.add', $page))->assertDontSee('আমার নানা');
    actingAs(ownerOf($page))->post(route('memorials.family.store', $page), $form + ['page' => $theirs->slug])->assertSessionHasErrors('name_bn');
    actingAs(ownerOf($page))->post(route('memorials.family.store', $page), $form + ['page' => $mine->slug])->assertSessionHasNoErrors();

    expect(FamilyLink::query()->value('from_person_id'))->toBe(Person::ofPage($mine)->id);
});

it('asks once which words a family uses, and uses them', function () {
    $page = malek();
    $father = relativeOn($page, ['name_bn' => 'রহিম']);
    $grandfather = relativeOn($page, ['name_bn' => 'করিম']);
    linkUp(LinkType::ParentOf, $father, Person::ofPage($page));
    linkUp(LinkType::ParentOf, $grandfather, $father);
    linkUp(LinkType::ParentOf, relativeOn($page, ['name_bn' => 'সেলিম']), relativeOn($page));
    $member = memberOf($page);
    $page->people()->where('name_bn', 'কামাল হোসেন')->update(['user_id' => $member->id]);
    Person::ofPage($page)->update(['gender' => Gender::Male]);

    actingAs($member)->get(route('memorials.family', $page))->assertSee(__('tree.words_question'))->assertSee('দাদা');
    actingAs($member)->from(route('memorials.family', $page))->post(route('kin-words'), ['kin_words' => 'thakurda'])->assertRedirect(route('memorials.family', $page));
    actingAs($member->refresh())->get(route('memorials.family', $page))->assertDontSee(__('tree.words_question'))->assertSee('ঠাকুরদা');
    actingAs($member)->post(route('kin-words'), ['kin_words' => 'other'])->assertSessionHasErrors('kin_words');
});

it('gives a visitor the words of the page\'s owner', function () {
    $page = malek();
    $father = relativeOn($page);
    linkUp(LinkType::ParentOf, $father, Person::ofPage($page));
    linkUp(LinkType::ParentOf, relativeOn($page), $father);
    $page->owner?->update(['kin_words' => null]);
    ownerOf($page)->forceFill(['kin_words' => 'thakurda'])->save();

    get(route('memorials.family', [$page, 'person' => $father->slug]))->assertOk();
    expect(FamilyTree::open($page->refresh(), null)->labels(Person::ofPage($page)))->toContain('ঠাকুরদা');
});

it('asks someone who came by invitation, once, about their mother\'s side', function () {
    $page = malek();
    $member = memberOf($page, ['invited_by' => $page->owner_id]);
    $member->forceFill(['kin_words' => 'dada'])->save();
    $kamal = personNamed('কামাল হোসেন');

    actingAs($member)->get(route('memorials.family', $page))->assertDontSee(__('tree.side_question'));
    $kamal->update(['user_id' => $member->id]);
    actingAs($member)->get(route('memorials.family', $page))->assertSee(__('tree.side_question'));
    actingAs($member)->post(route('memorials.family.side', $page), ['yes' => '1'])
        ->assertRedirect(route('memorials.family.add', [$page, 'to' => $kamal->slug, 'as' => 'mother']));
    actingAs($member)->get(route('memorials.family', $page))->assertDontSee(__('tree.side_question'));
});
```

- [ ] **Step 2: See it fail**

Run: `php artisan test --compact --filter=FamilyPageTest`
Expected: FAIL, route [memorials.family] not defined.

- [ ] **Step 3: Write the switch middleware, controller, routes and addresses**

Create `app/Http/Controllers/FamilyTreeController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Actions\AddRelative;
use App\Enums\KinWords;
use App\Enums\Relation;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use App\Support\PersonFacts;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Looking at a page's family and adding to it. Plain links and forms, so it works without a script. */
class FamilyTreeController extends Controller
{
    /** Parents, spouses, children, brothers and sisters of one person, who stands in the middle. */
    public function show(Request $request, Memorial $memorial): View
    {
        $tree = $this->tree($request, $memorial);
        $middle = $this->person($request, $tree, 'person');

        return view('tree.show', [
            'tree' => $tree,
            'middle' => $middle,
            'labels' => $tree->labels($middle),
            'canAdd' => $this->homeFor($tree, $middle) !== null,
            'asksWords' => $tree->isFamily() && $tree->viewer !== null && $tree->viewer->kin_words === null,
            'asksSide' => $this->asksSide($tree),
        ]);
    }

    public function add(Request $request, Memorial $memorial): View
    {
        $tree = $this->tree($request, $memorial);
        $to = $this->person($request, $tree, 'to');
        abort_if($this->homeFor($tree, $to) === null, 404);

        return view('tree.add', [
            'tree' => $tree,
            'to' => $to,
            'relations' => $this->possible($tree, $to),
            'chosen' => Relation::tryFrom((string) $request->query('as')),
            'partners' => $tree->partnersOf($to),
            'parents' => $tree->parentsOf($to),
            'pages' => $this->ownPages($tree),
        ]);
    }

    public function store(Request $request, Memorial $memorial, AddRelative $add): RedirectResponse
    {
        $tree = $this->tree($request, $memorial);
        $to = $this->person($request, $tree, 'to');
        $home = $this->homeFor($tree, $to);
        $user = $request->user();
        abort_if($home === null || $user === null, 404);

        $request->validate(['relation' => ['required', Rule::enum(Relation::class)]], ['relation.*' => __('tree.errors.relation')]);
        $page = $this->ownPages($tree)->firstWhere('slug', $request->input('page'));
        $otherParent = $tree->partnersOf($to)->firstWhere('slug', $request->input('other_parent'));

        $add->handle($tree, $home, $to, Relation::from((string) $request->input('relation')),
            $page !== null ? Person::ofPage($page) : PersonFacts::from($request), $user, $otherParent, $request->boolean('married'));

        return redirect()->to($tree->url('memorials.family', ['person' => $to->slug]))->with('status', __('tree.added'));
    }

    /** দাদা or ঠাকুরদা: asked once, changeable on the tree page. */
    public function words(Request $request): RedirectResponse
    {
        $request->validate(['kin_words' => ['required', Rule::enum(KinWords::class)]]);
        $request->user()?->forceFill(['kin_words' => $request->input('kin_words')])->save();

        return back();
    }

    /** A new member answers the one question about their mother's side; it is not asked again. */
    public function side(Request $request, Memorial $memorial): RedirectResponse
    {
        $tree = $this->tree($request, $memorial);
        abort_if($tree->viewer === null || ! $tree->isFamily(), 404);

        $memorial->members()->active()->where('user_id', $tree->viewer->id)->update(['asked_side_at' => now()]);
        if (! $request->boolean('yes') || $tree->you === null) {
            return redirect()->to($tree->url('memorials.family'));
        }

        $mother = $tree->parentsOf($tree->you)->first(fn (Person $parent): bool => $parent->gender?->value === 'female');

        return redirect()->to($tree->url('memorials.family.add', $mother === null
            ? ['to' => $tree->you->slug, 'as' => 'mother']
            : ['to' => $mother->slug, 'as' => 'father']));
    }

    /**
     * The tree this visitor may see, or "not found": a page they may not open, a page with no
     * tree, and one with nobody they may see all look the same.
     */
    private function tree(Request $request, Memorial $memorial): FamilyTree
    {
        $key = $request->input('key');
        abort_if(Gate::denies('view', [$memorial, is_string($key) ? $key : null]), 404);

        $user = $request->user();
        if ($user !== null && $user->can('growTree', $memorial)) {
            Person::ofPage($memorial);
        }
        $tree = FamilyTree::open($memorial, $user);
        abort_if($tree->root === null || (! $tree->isFamily() && ! $tree->hasRelatives()), 404);

        return $tree;
    }

    /** The person the address names, or the page's own; someone this visitor may not see is not found. */
    private function person(Request $request, FamilyTree $tree, string $field): Person
    {
        $slug = $request->input($field);
        $person = is_string($slug) && $slug !== '' ? $tree->find($slug) : $tree->root;
        abort_if($person === null, 404);

        return $person;
    }

    /** The page a relative of this person would belong to: the open one when it can, else the person's own. */
    private function homeFor(FamilyTree $tree, Person $to): ?Memorial
    {
        if (! $tree->viewer instanceof User) {
            return null;
        }
        $candidates = in_array($tree->page->id, $to->pageIds(), true) ? [$tree->page] : [];

        foreach ([...$candidates, $to->home, $to->memorial] as $page) {
            if ($page !== null && $tree->viewer->can('growTree', $page)) {
                return $page;
            }
        }

        return null;
    }

    /** @return list<Relation> */
    private function possible(FamilyTree $tree, Person $to): array
    {
        $parents = $tree->parentsOf($to);

        return array_values(array_filter(Relation::cases(), fn (Relation $relation): bool => match (true) {
            $relation->isParent() => $parents->count() < 2 && ! $parents->contains(fn (Person $parent): bool => $parent->gender === $relation->gender(null)),
            $relation === Relation::Brother, $relation === Relation::Sister => $parents->isNotEmpty(),
            default => true,
        }));
    }

    /**
     * Pages the viewer looks after whose person is not in this tree yet. Only for the owner of
     * the open page: two pages are joined when one person looks after both.
     *
     * @return Collection<int, Memorial>
     */
    private function ownPages(FamilyTree $tree): Collection
    {
        if ($tree->viewer === null || $tree->page->owner_id !== $tree->viewer->id) {
            return new Collection;
        }

        return $tree->viewer->memorials()->whereNull('notable_field')->where('is_living', false)
            ->whereKeyNot($tree->people->pluck('memorial_id')->filter()->all())->orderBy('name_bn')->get()->toBase();
    }

    private function asksSide(FamilyTree $tree): bool
    {
        return $tree->you !== null && $tree->viewer !== null && $tree->page->takesMembers()
            && $tree->page->members()->active()->whereNotNull('invited_by')->whereNull('asked_side_at')->where('user_id', $tree->viewer->id)->exists()
            && ! $tree->parentsOf($tree->you)->contains(fn (Person $parent): bool => $parent->gender?->value === 'female' && $tree->parentsOf($parent)->isNotEmpty());
    }
}
```

Create `app/Http/Middleware/FamilyTreeOn.php`:

```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** While the family tree is switched off, its addresses do not exist. */
class FamilyTreeOn
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('features.family_tree'), 404);

        return $next($request);
    }
}
```

Change `app/Support/FamilyTree.php`:

```diff
@@ -3,5 +3,7 @@
 namespace App\Support;
 
+use App\Enums\KinWords;
 use App\Enums\LinkType;
+use App\Enums\Visibility;
 use App\Models\FamilyLink;
 use App\Models\Memorial;
@@ -100,4 +102,43 @@ public function isInFamilyOf(Person $person): bool
     }
 
+    /**
+     * An address in this tree, with the secret key when the page was opened by its link.
+     *
+     * @param  array<string, string>  $query
+     */
+    public function url(string $route, array $query = []): string
+    {
+        return route($route, [$this->page, ...$query, ...$this->key()]);
+    }
+
+    /** The address of someone's own page, if this viewer may open it. */
+    public function pageUrl(Person $person): ?string
+    {
+        $page = $this->pageOf($person);
+
+        return $page === null ? null : route('memorials.show', [$page, ...($page->id === $this->page->id ? $this->key() : [])]);
+    }
+
+    /** @return array<string, string> */
+    public function key(): array
+    {
+        return $this->page->visibility === Visibility::Link && ! $this->isFamily() ? ['key' => $this->page->link_token] : [];
+    }
+
+    /**
+     * What each person is called: from the viewer's own side once they are in the tree,
+     * otherwise from the side of the person in the middle.
+     *
+     * @return array<int, string>
+     */
+    public function labels(Person $middle): array
+    {
+        $words = ($this->isFamily() ? $this->viewer?->kin_words : null) ?? $this->page->owner->kin_words ?? KinWords::Dada;
+        $kin = new Kinship($this, $this->you ?? $middle, $words);
+
+        return $this->people->map(fn (Person $person): string => $kin->name($person)
+            ?? ($this->you !== null ? __('kinship.you') : ($person->id === $this->root?->id ? __('kinship.middle') : '')))->all();
+    }
+
     /** @return Collection<int, Person> the father first */
     public function parentsOf(Person $person): Collection
```

Change `routes/web.php`:

```diff
@@ -10,4 +10,5 @@
 use App\Http\Controllers\Auth\VerifyEmailController;
 use App\Http\Controllers\DistrictController;
+use App\Http\Controllers\FamilyTreeController;
 use App\Http\Controllers\HomeController;
 use App\Http\Controllers\JoinController;
@@ -21,4 +22,5 @@
 use App\Http\Controllers\PageRequestController;
 use App\Http\Controllers\SearchController;
+use App\Http\Middleware\FamilyTreeOn;
 use App\Http\Middleware\SetLocale;
 use Illuminate\Support\Facades\Route;
@@ -39,4 +41,14 @@
 // A visitor's message; shown only after the family approves it.
 Route::post('/m/{memorial}/messages', [MemorialMessageController::class, 'store'])->middleware('throttle:30,1')->name('memorials.messages.store');
+// The family tree. While features.family_tree is off, none of these exist.
+Route::middleware(FamilyTreeOn::class)->controller(FamilyTreeController::class)->group(function () {
+    Route::get('/m/{memorial}/family', 'show')->name('memorials.family');
+    Route::middleware('auth')->group(function () {
+        Route::get('/m/{memorial}/family/add', 'add')->name('memorials.family.add');
+        Route::post('/m/{memorial}/family/add', 'store')->middleware('throttle:30,1')->name('memorials.family.store');
+        Route::post('/m/{memorial}/family/side', 'side')->name('memorials.family.side');
+        Route::post('/my/kin-words', 'words')->name('kin-words');
+    });
+});
 // An invitation to join a page's family, opened from WhatsApp.
 Route::get('/join/{token}', [JoinController::class, 'invited'])->middleware('throttle:30,1')->name('family.join');
```


- [ ] **Step 4: Write the words**

Change `lang/bn/tree.php`:

```diff
@@ -2,4 +2,45 @@
 
 return [
+    'title' => ':of পরিবার',
+    'child' => 'সন্তান',
+    'hint' => 'যাঁকে ছোঁবেন, তিনি মাঝে আসবেন।',
+    'first_hint' => 'একজন একজন করে গাছটি বড় করুন।',
+    'first_note' => 'শুধু নাম জানলেই চলবে। সাল বা ছবি পরে দিতে পারবেন।',
+    'siblings' => 'ভাইবোন',
+    'add' => 'আত্মীয় যোগ করুন',
+    'added' => 'গাছে যোগ হয়েছে।',
+    'open_page' => 'পাতা খুলুন',
+    'to_page' => ':name-এর স্মৃতির পাতা',
+    'state_page' => 'স্মৃতির পাতা আছে',
+    'state_name' => 'প্রয়াত, শুধু নাম',
+    'state_living' => 'জীবিত, শুধু পরিবার দেখে',
+    'words_question' => 'আপনাদের পরিবারে কী বলে ডাকেন?',
+    'words' => [
+        'dada' => 'দাদা, নানা, চাচা, ফুফু, খালা',
+        'thakurda' => 'ঠাকুরদা, দাদু, কাকা, পিসি, মাসি',
+    ],
+    'words_change' => 'বদলে এভাবে ডাকুন: :words',
+    'side_question' => 'আপনার নানাবাড়ির কথা যোগ করবেন?',
+    'side_yes' => 'হ্যাঁ, যোগ করি',
+    'side_later' => 'এখন না',
+    'not_legal' => 'এটি পরিবারের স্মৃতি থেকে লেখা, কোনো আইনি দলিল নয়।',
+    'who_is' => 'তিনি :name-এর কে হন?',
+    'name' => 'নাম',
+    'now' => 'তিনি এখন',
+    'living' => 'জীবিত',
+    'passed' => 'প্রয়াত',
+    'living_note' => 'জীবিত মানুষের নাম শুধু আপনার পরিবার দেখবে। তাঁর সম্মতি ছাড়া বাইরের কেউ দেখবে না।',
+    'passed_note' => 'এই পাতা যাঁরা খুলতে পারেন, সবাই তাঁর নাম দেখবেন।',
+    'birth_year' => 'জন্মের বছর (জানা থাকলে)',
+    'death_year' => 'মৃত্যুর বছর (জানা থাকলে)',
+    'birth_example' => 'যেমন ১৯৬৫',
+    'death_example' => 'যেমন ২০১৯',
+    'about' => 'আনুমানিক',
+    'other_parent' => 'তাঁর বাবা বা মা, যিনি আগে থেকে গাছে আছেন',
+    'not_known' => 'জানা নেই',
+    'married' => ':name-এর সাথে তাঁর বিয়ে হয়েছিল',
+    'own_page' => 'আপনার তৈরি কোনো পাতার মানুষ?',
+    'own_page_none' => 'না, নতুন নাম লিখব',
+    'save_add' => 'গাছে যোগ করুন',
     'errors' => [
         'self' => 'নিজের সাথে নিজের সম্পর্ক হয় না।',
```

Change `lang/en/tree.php`:

```diff
@@ -2,4 +2,45 @@
 
 return [
+    'title' => ':of family',
+    'child' => 'Child',
+    'hint' => 'Tap someone to bring them to the middle.',
+    'first_hint' => 'Grow the tree one person at a time.',
+    'first_note' => 'A name is enough. Years and photos can come later.',
+    'siblings' => 'Brothers and sisters',
+    'add' => 'Add a relative',
+    'added' => 'Added to the tree.',
+    'open_page' => 'Open page',
+    'to_page' => 'Memorial page of :name',
+    'state_page' => 'has a memorial page',
+    'state_name' => 'passed away, name only',
+    'state_living' => 'living, seen only by the family',
+    'words_question' => 'What do you call them in your family?',
+    'words' => [
+        'dada' => 'দাদা, নানা, চাচা, ফুফু, খালা',
+        'thakurda' => 'ঠাকুরদা, দাদু, কাকা, পিসি, মাসি',
+    ],
+    'words_change' => 'Use these words instead: :words',
+    'side_question' => "Would you like to add your mother's side?",
+    'side_yes' => 'Yes, add them',
+    'side_later' => 'Not now',
+    'not_legal' => "Written from a family's memory. It is not a legal document.",
+    'who_is' => 'Who are they to :name?',
+    'name' => 'Name',
+    'now' => 'They are',
+    'living' => 'Living',
+    'passed' => 'Passed away',
+    'living_note' => 'Only your family will see the name of a living person. Nobody else will without their consent.',
+    'passed_note' => 'Everyone who can open this page will see their name.',
+    'birth_year' => 'Year of birth (if known)',
+    'death_year' => 'Year of death (if known)',
+    'birth_example' => 'e.g. 1965',
+    'death_example' => 'e.g. 2019',
+    'about' => 'About',
+    'other_parent' => 'Their other parent',
+    'not_known' => 'Not known',
+    'married' => 'They were married to :name',
+    'own_page' => 'Someone from a page you made?',
+    'own_page_none' => 'No, I will write a new name',
+    'save_add' => 'Add to the tree',
     'errors' => [
         'self' => 'Nobody can be their own relative.',
```


- [ ] **Step 5: Write the look**

Change `resources/css/scene.css`:

```diff
@@ -142,4 +142,26 @@ .arch-photo {
 }
 
+/* Family tree: an arch has a page, a leaf has only a name, a circle is living. */
+.tree-badge { display: flex; align-items: center; justify-content: center; flex: none; width: 66px; height: 66px; font: 600 25px/1 var(--font-serif); }
+.tree-badge.is-leaf { border-radius: 4px 100% 4px 100%; background: var(--btn); color: var(--btn-ink); }
+.tree-badge.is-living { border: 2px solid var(--link); border-radius: 50%; background: var(--tint); box-shadow: 0 0 0 4px var(--solid) inset; color: var(--link); }
+.tree-badge.is-empty { border: 2px dashed var(--link); border-radius: 50%; background: var(--solid); color: var(--link); }
+.tree-badge.is-row { width: 42px; height: 42px; font-size: 17px; }
+.arch.arch-tree { width: 82px; margin: 14px 20px 14px; }
+.arch.arch-tree.is-middle { width: 118px; margin: 16px 26px 18px; }
+.tree-plate { width: 100%; padding: 8px 6px; border: 1px solid var(--rule); border-radius: 16px; background: var(--solid); color: var(--ink); text-align: center; overflow-wrap: anywhere; }
+.tree-plate.is-middle { background: var(--btn); border-color: var(--btn); color: var(--btn-ink); }
+.tree-plate.is-you { border: 2px solid var(--link); }
+.tree-line { display: block; width: 100%; height: 34px; overflow: visible; fill: none; stroke: var(--branch, #7d6a55); stroke-width: 2.5; stroke-linecap: round; }
+.scene[data-theme='night'] :is(.tree-line, .tree-row) { --branch: #a08c74; }
+/* In a row the badges stand on one line and the name plates start on one line, whatever their size. */
+.tree-row { --branch: #7d6a55; grid-template-rows: auto auto; row-gap: 0; }
+.tree-row > * { display: grid; grid-template-columns: minmax(0, 1fr); grid-row: span 2; grid-template-rows: subgrid; justify-items: center; }
+.tree-row > * > :first-child { align-self: end; margin-bottom: 8px; }
+.tree-row > * > .tree-plate { align-self: start; }
+.tree-row.is-pair::before { content: ''; grid-area: 1 / 1 / 2 / -1; align-self: end; width: 50%; margin-bottom: 40px; border-top: 2.5px solid var(--branch); justify-self: center; }
+.tree-row.is-pair > :first-child { grid-area: 1 / 1 / 3 / 2; }
+.tree-row.is-pair > :last-child { grid-area: 1 / 2 / 3 / 3; }
+
 .wreath { position: absolute; left: -26%; top: -16%; width: 152%; height: 134%; pointer-events: none; }
 .wreath > span { position: absolute; aspect-ratio: 1; }
```

Change `resources/views/components/scene/frame.blade.php`:

```diff
@@ -1,3 +1,3 @@
-@props(['person', 'small' => false, 'eager' => false])
+@props(['person', 'small' => false, 'eager' => false, 'wreath' => true])
 {{-- An arch around a portrait. scene.js paints the leaf wreath and adds the shiuli blossoms, all on the rim: never over the face. --}}
 <div {{ $attributes->class(['arch', 'arch-small' => $small]) }}>
@@ -10,4 +10,4 @@
         </svg>
     @endif
-    <span class="wreath" data-blooms="{{ $small ? 5 : 10 }}" aria-hidden="true"><canvas data-k="wreath"></canvas></span>
+    @if ($wreath)<span class="wreath" data-blooms="{{ $small ? 5 : 10 }}" aria-hidden="true"><canvas data-k="wreath"></canvas></span>@endif
 </div>
```

Create `resources/views/components/tree/badge.blade.php`:

```blade
@props(['tree', 'person', 'middle' => false, 'row' => false, 'wreath' => true])
{{-- Shape carries the meaning: an arch has a page, a leaf has passed away with only a name, a circle is living. --}}
@php
    $page = $tree->pageOf($person);
    $name = $tree->shown($person)->name;
    preg_match('/^\p{L}(?:\x{09CD}\p{L})*\p{M}*/u', $name, $letter);
@endphp
@if ($page !== null && ! $row)
    <x-scene.frame :person="['photo' => $page->portrait?->thumbUrl(), 'name' => '']" small :wreath="$wreath" @class(['arch-tree', 'is-middle' => $middle]) />
@else
    <span aria-hidden="true" @class(['tree-badge', 'is-row' => $row, $tree->shown($person)->is_living ? 'is-living' : 'is-leaf'])>{{ $letter[0] ?? '' }}</span>
@endif
```

Create `resources/views/components/tree/person.blade.php`:

```blade
@props(['tree', 'person', 'label' => '', 'middle' => false, 'wreath' => true])
{{-- One person: the whole card is one link. The one in the middle opens their page or their own screen. --}}
@php
    $shown = $tree->shown($person);
    $isYou = $tree->you?->is($person) ?? false;
    $href = $middle ? $tree->pageUrl($person) : $tree->url('memorials.family', ['person' => $person->slug]);
    $state = $tree->pageOf($person) ? 'tree.state_page' : ($shown->is_living ? 'tree.state_living' : 'tree.state_name');
@endphp
<{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class(['flex min-w-0 flex-col items-center justify-end gap-2']) }}>
    <x-tree.badge :tree="$tree" :person="$person" :middle="$middle" :wreath="$wreath" />
    <span @class(['tree-plate', 'is-middle' => $middle, 'is-you' => $isYou && ! $middle])>
        <span class="block text-ui leading-[1.5] font-medium">{{ $shown->name }}</span>
        @if ($label !== '')<span @class(['block text-meta leading-[1.5]', 'text-sage' => ! $middle])>{{ $label }}</span>@endif
        <x-life-years :memorial="$shown" class="block text-label leading-[1.5]" />
        <span class="sr-only">{{ __($state) }}</span>
        @if ($middle && $href)<span class="mt-1 block text-meta underline underline-offset-4">{{ __('tree.open_page') }}</span>@endif
    </span>
</{{ $href ? 'a' : 'div' }}>
```

Create `resources/views/components/tree/place.blade.php`:

```blade
@props(['tree', 'to', 'as' => null])
{{-- An empty place that asks to be filled. --}}
<a href="{{ $tree->url('memorials.family.add', ['to' => $to->slug, ...($as ? ['as' => $as->value] : [])]) }}" rel="nofollow" {{ $attributes->class(['flex min-w-0 flex-col items-center justify-end gap-2']) }}>
    <span aria-hidden="true" class="tree-badge is-empty">+</span>
    <span class="text-meta font-medium text-sage"><span class="sr-only">{{ __('tree.add') }}: </span>{{ $as?->label($to->gender) ?? __('tree.child') }}</span>
</a>
```


- [ ] **Step 6: Write the pages**

Create `resources/views/tree/add.blade.php`:

```blade
@php
    use App\Enums\Relation;

    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $select = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink';
    $label = 'text-label font-medium text-ink';
    $name = $tree->shown($to)->name;
    $old = old('relation', $chosen?->value);
@endphp
<x-layouts.app :title="__('tree.add')" :noindex="true" mood="still">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __('tree.add') }}</h1>
                <p class="leading-[1.7]">{{ __('tree.who_is', ['name' => $name]) }}</p>
            </div>
            <form method="POST" action="{{ $tree->url('memorials.family.store') }}" novalidate class="glass sheet group flex flex-col gap-5">
                @csrf
                <input type="hidden" name="to" value="{{ $to->slug }}">
                <fieldset class="flex min-w-0 flex-col" @error('relation') aria-describedby="relation-error" @enderror>
                    <legend class="sr-only">{{ __('tree.who_is', ['name' => $name]) }}</legend>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach ($relations as $relation)
                            <label class="flex min-h-12 cursor-pointer items-center justify-center rounded-full border border-field bg-surface-raised px-2 text-center text-ui leading-tight text-ink has-checked:border-sage has-checked:bg-sage has-checked:text-surface-raised has-focus-visible:outline-2 has-focus-visible:outline-gold">
                                <input type="radio" name="relation" id="is-{{ $relation->value }}" value="{{ $relation->value }}" class="sr-only" @checked($old === $relation->value)>{{ $relation->label($to->gender) }}
                            </label>
                        @endforeach
                    </div>
                    @if (! in_array(Relation::Brother, $relations, true))
                        <p class="mt-2 text-meta leading-[1.6] text-muted">{{ __('tree.errors.parent_first') }}</p>
                    @endif
                    @error('relation') <p id="relation-error" role="alert" class="mt-2 text-meta leading-[1.6] text-gold">{{ $message }}</p> @enderror
                </fieldset>

                @if ($pages->isNotEmpty())
                    <div class="flex flex-col gap-2">
                        <label for="own-page" class="{{ $label }}">{{ __('tree.own_page') }}</label>
                        <select id="own-page" name="page" class="{{ $select }}">
                            <option value="">{{ __('tree.own_page_none') }}</option>
                            @foreach ($pages as $page)
                                <option value="{{ $page->slug }}" @selected(old('page') === $page->slug)>{{ $page->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="flex flex-col gap-5 group-has-[#own-page_option:checked:not([value=''])]:hidden">
                    @include('tree.facts', ['person' => null])
                </div>

                {{-- For a child: who the other parent is. --}}
                @if ($partners->isNotEmpty())
                    <div class="hidden flex-col gap-2 group-has-[#is-son:checked]:flex group-has-[#is-daughter:checked]:flex">
                        <label for="other-parent" class="{{ $label }}">{{ __('tree.other_parent') }}</label>
                        <select id="other-parent" name="other_parent" class="{{ $select }}">
                            @foreach ($partners as $partner)
                                <option value="{{ $partner->slug }}" @selected(old('other_parent') === $partner->slug)>{{ $tree->shown($partner)->name }}</option>
                            @endforeach
                            <option value="" @selected(old('other_parent') === '')>{{ __('tree.not_known') }}</option>
                        </select>
                    </div>
                @endif
                {{-- For a second parent: are the two married? --}}
                @if ($parents->count() === 1)
                    <label class="hidden min-h-11 cursor-pointer items-center gap-3 text-ui group-has-[#is-father:checked]:flex group-has-[#is-mother:checked]:flex">
                        <input type="hidden" name="married" value="0"><input type="checkbox" name="married" value="1" class="size-5 shrink-0 accent-sage" @checked(old('married', '1') === '1')>
                        {{ __('tree.married', ['name' => $tree->shown($parents->first())->name]) }}
                    </label>
                @endif
                <button type="submit" class="{{ $main }}">{{ __('tree.save_add') }}</button>
                <a href="{{ $tree->url('memorials.family', ['person' => $to->slug]) }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('family.back') }}</a>
            </form>
        </div>
    </div>
</x-layouts.app>
```

Create `resources/views/tree/facts.blade.php`:

```blade
{{-- Name, living or passed away, and years. $person is null for someone new. The form carries "group". --}}
@php
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $pill = 'flex min-h-12 cursor-pointer items-center justify-center rounded-full border border-field bg-surface-raised px-2 text-ui text-ink has-checked:border-sage has-checked:bg-sage has-checked:text-surface-raised has-focus-visible:outline-2 has-focus-visible:outline-gold';
    $living = old('living', $person === null ? null : ($person->is_living ? 'yes' : 'no'));
@endphp
<div class="flex flex-col gap-2">
    <label for="name-bn" class="{{ $label }}">{{ __('tree.name') }}</label>
    <input id="name-bn" name="name_bn" type="text" maxlength="120" autocomplete="off" value="{{ old('name_bn', $person?->name_bn) }}" class="{{ $field }}"
        @error('name_bn') aria-invalid="true" aria-describedby="name-bn-error" @enderror>
    @error('name_bn') <p id="name-bn-error" class="{{ $error }}">{{ $message }}</p> @enderror
</div>
@if ($facts ?? true)
    <fieldset class="flex min-w-0 flex-col" @error('living') aria-describedby="living-error" @enderror>
        <legend class="{{ $label }} mb-2">{{ __('tree.now') }}</legend>
        <div class="grid grid-cols-2 gap-2">
            @foreach (['yes' => 'tree.living', 'no' => 'tree.passed'] as $value => $text)
                <label class="{{ $pill }}"><input type="radio" id="living-{{ $value }}" name="living" value="{{ $value }}" class="sr-only" @checked($living === $value)>{{ __($text) }}</label>
            @endforeach
        </div>
        @error('living') <p id="living-error" class="{{ $error }} mt-2">{{ $message }}</p> @enderror
        {{-- Who will see the name, before it is saved. --}}
        <p class="mt-3 hidden rounded-card bg-sage-tint p-4 text-meta leading-[1.7] group-has-[#living-yes:checked]:block">{{ __('tree.living_note') }}</p>
        <p class="mt-3 hidden rounded-card bg-sage-tint p-4 text-meta leading-[1.7] group-has-[#living-no:checked]:block">{{ __('tree.passed_note') }}</p>
    </fieldset>
    @foreach (['birth', 'death'] as $which)
        <div @class(['flex flex-col gap-1', 'group-has-[#living-yes:checked]:hidden' => $which === 'death'])>
            <label for="{{ $which }}-year" class="{{ $label }} mb-1">{{ __("tree.{$which}_year") }}</label>
            <input id="{{ $which }}-year" name="{{ $which }}_year" type="text" inputmode="numeric" maxlength="4" autocomplete="off" placeholder="{{ __("tree.{$which}_example") }}"
                value="@digits((string) old($which.'_year', $person?->{$which.'_year'}))" class="{{ $field }}" @error($which.'_year') aria-invalid="true" aria-describedby="{{ $which }}-year-error" @enderror>
            @error($which.'_year') <p id="{{ $which }}-year-error" class="{{ $error }}">{{ $message }}</p> @enderror
            <label class="flex min-h-11 cursor-pointer items-center gap-3 text-meta"><input type="checkbox" name="{{ $which }}_about" value="1" class="size-5 accent-sage" @checked(old($which.'_about', $person?->{$which.'_about'}))>{{ __('tree.about') }}</label>
        </div>
    @endforeach
@endif
```

Create `resources/views/tree/show.blade.php`:

```blade
@php
    use App\Enums\KinWords;
    use App\Enums\Relation;
    use App\Support\Kinship;

    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $outline = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid bg-surface-raised px-6 text-center text-ui font-medium text-sage hover:bg-sage-tint';
    $name = $tree->shown($middle)->name;
    $title = __('tree.title', ['of' => Kinship::possessive($name)]);
    $parents = $tree->parentsOf($middle);
    $siblings = $tree->siblingsOf($middle);
    $partners = $tree->partnersOf($middle);
    $children = $tree->childrenOf($middle);
    /* Each partner with their own children, then children whose other parent is not known. */
    $rows = $partners->map(fn ($partner) => [$partner, $children->filter(fn ($child) => $tree->parentsOf($child)->contains('id', $partner->id))]);
    $rest = $children->filter(fn ($child) => $tree->parentsOf($child)->count() < 2);
    if ($rows->isEmpty() || $rest->isNotEmpty()) {
        $rows->push([null, $rest]);
    }
    $wreath = $parents->count() + $partners->count() + $children->count() < 12;
    $isAlone = ! $tree->hasRelatives();
@endphp
<x-layouts.app :title="$title" :noindex="true" mood="calm">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            @if (session('status'))
                <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ session('status') }}</p>
            @endif
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ $title }}</h1>
                <p class="leading-[1.7]">{{ __($isAlone ? 'tree.first_hint' : 'tree.hint') }}</p>
            </div>

            @if ($asksWords)
                <form method="POST" action="{{ route('kin-words') }}" class="glass sheet flex flex-col gap-3">
                    @csrf
                    <p class="font-medium text-ink">{{ __('tree.words_question') }}</p>
                    @foreach (KinWords::cases() as $set)
                        <button type="submit" name="kin_words" value="{{ $set->value }}" class="{{ $outline }}">{{ __('tree.words.'.$set->value) }}</button>
                    @endforeach
                </form>
            @elseif ($asksSide)
                <form method="POST" action="{{ $tree->url('memorials.family.side') }}" class="glass sheet flex flex-col gap-3">
                    @csrf
                    <p class="font-medium text-ink">{{ __('tree.side_question') }}</p>
                    <button type="submit" name="yes" value="1" class="{{ $main }}">{{ __('tree.side_yes') }}</button>
                    <button type="submit" name="yes" value="0" class="{{ $outline }}">{{ __('tree.side_later') }}</button>
                </form>
            @endif

            <div class="flex flex-col">
                {{-- Parents --}}
                @if ($parents->isNotEmpty() || $canAdd)
                    <div @class(['tree-row grid grid-cols-2 gap-x-4', 'is-pair' => $parents->count() === 2])>
                        @foreach ($parents as $parent)
                            <x-tree.person :tree="$tree" :person="$parent" :label="$labels[$parent->id]" :wreath="$wreath" />
                        @endforeach
                        @if ($canAdd && $parents->count() < 2)
                            @foreach ([Relation::Father, Relation::Mother] as $place)
                                @if (! $parents->contains(fn ($parent) => $parent->gender === $place->gender(null) || $parent->gender === null))
                                    <x-tree.place :tree="$tree" :to="$middle" :as="$place" />
                                @endif
                            @endforeach
                        @endif
                    </div>
                    <svg viewBox="0 0 100 34" preserveAspectRatio="none" aria-hidden="true" class="tree-line"><path vector-effect="non-scaling-stroke" @if ($parents->isEmpty()) stroke-dasharray="2 7" @endif d="M50 0V14Q26 14 26 34" /></svg>
                @endif

                {{-- The person, with each spouse and their children --}}
                @foreach ($rows as [$partner, $theirs])
                    <div @class(['tree-row grid grid-cols-2 gap-x-4', 'is-pair' => $partner !== null, 'mt-8' => ! $loop->first])>
                        @if ($loop->first)
                            <x-tree.person :tree="$tree" :person="$middle" :label="$labels[$middle->id]" middle />
                        @else
                            <p class="text-center text-meta text-muted"><span></span><span>{{ $name }}</span></p>
                        @endif
                        @if ($partner)
                            <x-tree.person :tree="$tree" :person="$partner" :label="$labels[$partner->id]" :wreath="$wreath" />
                        @elseif ($canAdd && $partners->isEmpty())
                            <x-tree.place :tree="$tree" :to="$middle" :as="Relation::Spouse" />
                        @endif
                    </div>
                    @if ($theirs->isNotEmpty() || ($canAdd && $children->isEmpty() && $loop->last))
                        @php($across = min(3, max(1, $theirs->count())))
                        <svg viewBox="0 0 100 34" preserveAspectRatio="none" aria-hidden="true" class="tree-line">
                            @for ($i = 0; $i < $across; $i++)
                                <path vector-effect="non-scaling-stroke" @if ($theirs->isEmpty()) stroke-dasharray="2 7" @endif d="M50 0V8Q{{ 100 / $across * ($i + 0.5) }} 8 {{ 100 / $across * ($i + 0.5) }} 34" />
                            @endfor
                        </svg>
                        <div @class(['tree-row grid gap-x-3', 'grid-cols-1 justify-items-center' => $across === 1, 'grid-cols-2' => $across === 2, 'grid-cols-3' => $across === 3])>
                            @forelse ($theirs as $child)
                                <x-tree.person :tree="$tree" :person="$child" :label="$labels[$child->id]" :wreath="$wreath" class="max-w-44 w-full justify-self-center" />
                            @empty
                                <x-tree.place :tree="$tree" :to="$middle" />
                            @endforelse
                        </div>
                    @endif
                @endforeach
            </div>

            @if ($siblings->isNotEmpty())
                <section aria-labelledby="siblings-heading" class="glass sheet flex flex-col gap-1">
                    <h2 id="siblings-heading" class="font-serif text-xl font-medium text-ink">{{ __('tree.siblings') }}</h2>
                    <ul>
                        @foreach ($siblings as $sibling)
                            <li>
                                <a href="{{ $tree->url('memorials.family', ['person' => $sibling->slug]) }}" class="flex min-h-14 items-center gap-3.5 py-1.5">
                                    <x-tree.badge :tree="$tree" :person="$sibling" row />
                                    <span class="flex min-w-0 grow flex-col">
                                        <span class="font-medium text-ink">{{ $tree->shown($sibling)->name }}</span>
                                        <span class="text-meta leading-[1.5]">{{ $labels[$sibling->id] }} <x-life-years :memorial="$tree->shown($sibling)" class="before:content-['·_']" /></span>
                                    </span>
                                    <x-icon name="chevron-right" class="size-5 text-sage" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($isAlone)
                <p class="text-center leading-[1.7]">{{ __('tree.first_note') }}</p>
            @endif
            <div class="flex flex-col gap-2.5">
                @if ($canAdd)
                    <a href="{{ $tree->url('memorials.family.add', ['to' => $middle->slug]) }}" rel="nofollow" class="{{ $main }}">{{ __('tree.add') }}</a>
                @endif
                <a href="{{ $tree->url('memorials.show') }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('tree.to_page', ['name' => $tree->page->name]) }}</a>
            </div>

            @if ($tree->isFamily() && $tree->viewer?->kin_words)
                <form method="POST" action="{{ route('kin-words') }}" class="self-center">
                    @csrf
                    @php($other = $tree->viewer->kin_words === KinWords::Dada ? KinWords::Thakurda : KinWords::Dada)
                    <button type="submit" name="kin_words" value="{{ $other->value }}" class="inline-flex min-h-11 cursor-pointer items-center text-meta text-muted underline underline-offset-4">{{ __('tree.words_change', ['words' => __('tree.words.'.$other->value)]) }}</button>
                </form>
            @endif
            <p class="text-center text-meta leading-[1.6] text-muted">{{ __('tree.not_legal') }}</p>
        </div>
    </div>
</x-layouts.app>
```

- [ ] **Step 7: Also**

Look at `design/family-tree/` for the close family, first time and add screens. Run `npm run build`, then open the page at 390px: no sideways scroll, every tap target at least 44px.

- [ ] **Step 8: See it pass, check everything**

Run at the same time:

```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact --parallel --processes=3
vendor/bin/phpstan analyse
```

Expected: all pass, 0 errors.

- [ ] **Step 9: Commit, tick the task in `.scratch/roadmap.md`, report and stop**

```bash
git add -A
git commit -m "feat: close family page and adding relatives" -m "Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>"
```

---

### Task 7: The page of one person

**Files:**
- Create: `app/Actions/RemovePerson.php`, `app/Http/Controllers/PersonController.php`, `resources/views/tree/edit.blade.php`, `resources/views/tree/person.blade.php`
- Modify: `app/Http/Controllers/MemorialController.php`, `app/Livewire/FamilyManager.php`, `app/Livewire/MemorialEditor.php`, `app/Models/MemorialInvite.php`, `app/Models/Person.php`, `app/Policies/PersonPolicy.php`, `lang/bn/tree.php`, `lang/en/tree.php`, `resources/views/components/tree/person.blade.php`, `resources/views/memorial-editor.blade.php`, `routes/web.php`
- Test: `tests/Feature/PersonPageTest.php`

**Interfaces:**
- Consumes: `PersonPolicy`, `MemorialInvite::issue(..., $as)`, `FamilyTree::labels()`, view `tree.facts`.
- Produces: routes `people.{show,edit,update,destroy,claim,unclaim,invite,connect,unlink}` at `/my/family/{person}`
- Produces: `RemovePerson::handle(Person): void`, `Person::claimFor(User): void`, `PersonPolicy::unclaim`, `unlink`; `memorials.create?person={slug}`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/PersonPageTest.php`:

```php
<?php

use App\Enums\Gender;
use App\Enums\LinkType;
use App\Livewire\FamilyManager;
use App\Livewire\MemorialEditor;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\MemorialInvite;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(fn () => config()->set('features.family_tree', true));

/** @return array{0: Memorial, 1: User, 2: Person} a page, its owner, and a living son of its person */
function withSon(): array
{
    $page = familyPage();
    $son = relativeOn($page, ['name_bn' => 'কামাল', 'is_living' => true]);
    linkUp(LinkType::ParentOf, Person::ofPage($page), $son);

    return [$page, $page->owner ?? throw new RuntimeException('no owner'), $son];
}

it('does not exist for anyone outside the family, whatever they try', function () {
    [$page, , $son] = withSon();
    foreach ([User::factory()->create(), User::factory()->create(['is_admin' => true]), memberOf($page, ['status' => 'pending'])] as $user) {
        actingAs($user)->get(route('people.show', $son))->assertNotFound();
        actingAs($user)->get(route('people.edit', $son))->assertNotFound();
        actingAs($user)->put(route('people.update', $son), ['name_bn' => 'অন্য', 'living' => 'no'])->assertNotFound();
        actingAs($user)->delete(route('people.destroy', $son))->assertNotFound();
        actingAs($user)->post(route('people.claim', $son))->assertNotFound();
        actingAs($user)->post(route('people.invite', $son))->assertNotFound();
        actingAs($user)->post(route('people.connect', $son))->assertNotFound();
    }
    expect($son->refresh()->only('name_bn', 'is_living', 'user_id'))->toBe(['name_bn' => 'কামাল', 'is_living' => true, 'user_id' => null])
        ->and(MemorialInvite::query()->count())->toBe(0);
});

it('does not exist while the switch is off', function () {
    [, $owner, $son] = withSon();
    config()->set('features.family_tree', false);

    actingAs($owner)->get(route('people.show', $son))->assertNotFound();
});

it('lets the owner and whoever added someone correct them, and no other member', function () {
    [$page, $owner, $son] = withSon();
    $adder = memberOf($page);
    $son->update(['added_by' => $adder->id]);
    $form = ['name_bn' => 'কামাল হোসেন', 'living' => 'no', 'death_year' => '২০২০', 'gender' => 'male'];

    actingAs(memberOf($page))->get(route('people.show', $son))->assertOk()->assertDontSee(__('tree.remove'));
    actingAs(memberOf($page))->put(route('people.update', $son), $form)->assertNotFound();
    actingAs($adder)->put(route('people.update', $son), $form)->assertRedirect(route('people.show', $son));
    expect($son->refresh()->only('name_bn', 'is_living', 'death_year'))->toBe(['name_bn' => 'কামাল হোসেন', 'is_living' => false, 'death_year' => 2020]);

    actingAs($owner)->put(route('people.update', $son), ['name_bn' => 'কামাল', 'living' => 'yes'])->assertSessionHasNoErrors();
    expect($son->refresh()->is_living)->toBeTrue();
});

it('lets the person themselves correct their name but not whether they are living', function () {
    [$page, , $son] = withSon();
    $self = memberOf($page);
    $son->update(['user_id' => $self->id]);

    actingAs($self)->get(route('people.edit', $son))->assertOk()->assertDontSee('name="living"', false);
    actingAs($self)->put(route('people.update', $son), ['name_bn' => 'কামাল হোসেন', 'living' => 'no'])->assertSessionHasNoErrors();

    expect($son->refresh()->only('name_bn', 'is_living'))->toBe(['name_bn' => 'কামাল হোসেন', 'is_living' => true]);
});

it('changes only the gender of someone who has a page', function () {
    [$page, $owner] = withSon();
    $root = Person::ofPage($page);

    actingAs($owner)->put(route('people.update', $root), ['name_bn' => 'অন্য নাম', 'living' => 'yes', 'gender' => 'male'])->assertSessionHasNoErrors();

    expect($root->refresh()->only('name_bn', 'is_living', 'gender'))->toBe(['name_bn' => $page->name_bn, 'is_living' => false, 'gender' => Gender::Male]);
});

it('removes a name with its links and leaves the people around it', function () {
    [$page, $owner, $son] = withSon();
    $grandson = relativeOn($page);
    linkUp(LinkType::ParentOf, $son, $grandson);

    actingAs($owner)->get(route('people.show', $son))->assertSee('২ জনের');
    actingAs($owner)->delete(route('people.destroy', $son))->assertRedirect(route('memorials.family', $page));

    expect(Person::query()->whereKey($son->id)->exists())->toBeFalse()
        ->and(Person::query()->whereKey($grandson->id)->exists())->toBeTrue()
        ->and(FamilyLink::query()->count())->toBe(0);
    actingAs($owner)->delete(route('people.destroy', Person::ofPage($page)))->assertNotFound();
});

it('takes someone with a page out of the tree and leaves the page and its own names', function () {
    [$page, $owner, $son] = withSon();
    $own = familyPage();
    $son->update(['memorial_id' => $own->id]);
    $addedThere = relativeOn($own);
    linkUp(LinkType::ParentOf, $son, $addedThere);

    actingAs($owner)->delete(route('people.destroy', $son))->assertRedirect();

    expect($son->refresh()->home_memorial_id)->toBe($own->id)
        ->and(Memorial::query()->whereKey($own->id)->exists())->toBeTrue()
        ->and(FamilyLink::query()->sole()->to_person_id)->toBe($addedThere->id);
});

it('marks an entry as yours once, and lets you take it back', function () {
    [$page, $owner, $son] = withSon();
    $member = memberOf($page);
    $brother = relativeOn($page, ['is_living' => true]);

    actingAs($member)->post(route('people.claim', $son))->assertRedirect();
    expect($son->refresh()->user_id)->toBe($member->id);
    actingAs($member)->post(route('people.claim', $brother))->assertNotFound();
    actingAs($owner)->post(route('people.claim', $son))->assertNotFound();

    actingAs($member)->delete(route('people.unclaim', $son))->assertRedirect();
    expect($son->refresh()->user_id)->toBeNull();
    actingAs($member)->post(route('people.claim', $son));
    actingAs(memberOf($page))->delete(route('people.unclaim', $son))->assertNotFound();
    actingAs($owner)->delete(route('people.unclaim', $son))->assertRedirect();
    expect($son->refresh()->user_id)->toBeNull();
});

it('makes the entry theirs only after the family says yes to the person invited as it', function () {
    [$page, $owner, $son] = withSon();
    actingAs($owner)->post(route('people.invite', $son))->assertRedirect(route('people.show', $son));
    $url = (string) session('invite_url');
    $kamal = User::factory()->create();

    actingAs($kamal)->get($url)->assertOk()->assertDontSee('কামাল');
    actingAs($kamal)->post($url, ['name' => 'কামাল', 'relation' => 'ছেলে'])->assertRedirect();
    expect($son->refresh()->user_id)->toBeNull();

    Auth::login($owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('confirm', $page->members()->sole()->id);
    expect($son->refresh()->user_id)->toBe($kamal->id);
});

it('makes a page for a name, with its years, and joins the two', function () {
    [$page] = withSon();
    $name = relativeOn($page, ['name_bn' => 'রহিম উদ্দিন', 'birth_year' => 1898, 'birth_about' => true]);
    $member = memberOf($page);

    actingAs($member)->get(route('memorials.create', ['person' => $name->slug]))->assertOk();
    Livewire::test(MemorialEditor::class, ['person' => $name])
        ->assertSet('nameBn', 'রহিম উদ্দিন')->assertSet('birthPrecision', 'about')->assertSet('birthValue', '1898')
        ->call('save')->assertHasNoErrors();

    $made = $name->refresh()->memorial;
    expect($made?->owner_id)->toBe($member->id)
        ->and($name->home_memorial_id)->toBe($page->id);
});

it('makes no page for the living, or by a stranger', function () {
    [$page, $owner, $son] = withSon();
    $name = relativeOn($page);

    actingAs($owner)->get(route('memorials.create', ['person' => $son->slug]))->assertNotFound();
    actingAs(User::factory()->create())->get(route('memorials.create', ['person' => $name->slug]))->assertNotFound();
    Livewire::test(MemorialEditor::class, ['person' => $name])->assertForbidden();
});

it('connects a page the owner already has, and never one with a tree or someone else\'s', function () {
    [$page, $owner] = withSon();
    $name = relativeOn($page, ['name_bn' => 'রহিম']);
    $free = familyPage(['owner_id' => $owner->id, 'name_bn' => 'রহিম উদ্দিন']);
    Person::ofPage($free);
    $grown = familyPage(['owner_id' => $owner->id, 'name_bn' => 'বড় গাছ']);
    linkUp(LinkType::ParentOf, relativeOn($grown), Person::ofPage($grown));
    $theirs = familyPage(['name_bn' => 'অন্যের পাতা']);

    actingAs($owner)->get(route('people.show', $name))->assertSee('রহিম উদ্দিন')->assertDontSee('বড় গাছ')->assertDontSee('অন্যের পাতা');
    foreach ([$grown, $theirs, $page] as $refused) {
        actingAs($owner)->post(route('people.connect', $name), ['page' => $refused->slug])->assertSessionHasErrors('page');
    }
    actingAs($owner)->post(route('people.connect', $name), ['page' => $free->slug])->assertSessionHasNoErrors();

    expect(Person::query()->where('memorial_id', $free->id)->sole()->is($name))->toBeTrue();
});

it('lets the owner of either page part two joined trees, also after one has moved', function () {
    [$page, $owner] = withSon();
    $other = familyPage(['owner_id' => $owner->id, 'name_bn' => 'গোপন পাতা']);
    $link = linkUp(LinkType::SpouseOf, $root = Person::ofPage($page), Person::ofPage($other));
    $other->update(['owner_id' => User::factory()->create()->id]);

    actingAs(memberOf($page))->delete(route('people.unlink', [$root, $link]))->assertNotFound();
    actingAs($owner)->get(route('people.show', $root))->assertSee(__('tree.another_page'))->assertDontSee('গোপন পাতা');
    actingAs($owner)->delete(route('people.unlink', [$root, $link]))->assertRedirect();

    expect(FamilyLink::query()->whereKey($link->id)->exists())->toBeFalse();
});
```

- [ ] **Step 2: See it fail**

Run: `php artisan test --compact --filter=PersonPageTest`
Expected: FAIL, route [people.show] not defined.

- [ ] **Step 3: Write the actions, controller, policy and routes**

Create `app/Actions/RemovePerson.php`:

```php
<?php

namespace App\Actions;

use App\Models\FamilyLink;
use App\Models\Person;
use Illuminate\Support\Facades\DB;

/**
 * Take someone out of a tree. A name is deleted with its links; the people around it stay.
 * Someone with a page of their own keeps the page, and whatever that page's family added to it.
 */
class RemovePerson
{
    public function handle(Person $person): void
    {
        DB::transaction(function () use ($person): void {
            $person = Person::query()->lockForUpdate()->findOrFail($person->id);
            if ($person->memorial_id === null) {
                $person->delete();

                return;
            }

            $theirs = Person::query()->where('home_memorial_id', $person->memorial_id)->orWhere('memorial_id', $person->memorial_id)->pluck('id')->all();
            FamilyLink::query()->where(fn ($query) => $query
                ->where(fn ($link) => $link->where('from_person_id', $person->id)->whereNotIn('to_person_id', $theirs))
                ->orWhere(fn ($link) => $link->where('to_person_id', $person->id)->whereNotIn('from_person_id', $theirs)))->delete();
            $person->update(['home_memorial_id' => $person->memorial_id, 'added_by' => null]);
        });
    }
}
```

Change `app/Http/Controllers/MemorialController.php`:

```diff
@@ -9,4 +9,5 @@
 use App\Models\Media;
 use App\Models\Memorial;
+use App\Models\Person;
 use chillerlan\QRCode\Common\EccLevel;
 use chillerlan\QRCode\QRCode;
@@ -91,7 +92,12 @@ private function pageUrl(Memorial $memorial): string
     }
 
-    public function create(): View
+    /** An empty form, or one with the name and years of someone in the family tree. */
+    public function create(Request $request): View
     {
-        return view('memorial-editor', ['memorial' => null, 'own' => false]);
+        $slug = $request->query('person');
+        $person = is_string($slug) && config('features.family_tree') ? Person::query()->where('slug', $slug)->first() : null;
+        abort_if($person !== null && Gate::denies('makePage', $person), 404);
+
+        return view('memorial-editor', ['memorial' => null, 'own' => false, 'person' => $person]);
     }
```

Create `app/Http/Controllers/PersonController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Actions\RemovePerson;
use App\Enums\Gender;
use App\Livewire\FamilyManager;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\MemorialInvite;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use App\Support\PersonFacts;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/** One entry in the tree, for the family that looks after it. To anyone else it does not exist. */
class PersonController extends Controller
{
    public function show(Request $request, Person $person): View
    {
        $this->allow('view', $person);
        $tree = FamilyTree::open($this->pageFor($this->user($request), $person), $request->user());
        $links = FamilyLink::query()->touching([$person->id])->with(['from', 'to'])->get();

        return view('tree.person', [
            'person' => $person,
            'tree' => $tree,
            'label' => $tree->people->has($person->id) ? $tree->labels($person)[$person->id] : '',
            'pages' => Gate::allows('connectPage', $person) ? $this->freePages($this->user($request)) : new Collection,
            'linkCount' => $links->count(),
            'otherPages' => $links->filter(fn (FamilyLink $link): bool => $link->from->home_memorial_id !== $link->to->home_memorial_id && Gate::allows('unlink', [$person, $link])),
        ]);
    }

    public function edit(Person $person): View
    {
        $this->allow('update', $person);

        return view('tree.edit', ['person' => $person, 'facts' => $this->mayWriteFacts($person)]);
    }

    public function update(Request $request, Person $person): RedirectResponse
    {
        $this->allow('update', $person);

        if ($person->memorial_id !== null) {
            $changes = [];
        } elseif ($this->mayWriteFacts($person)) {
            $changes = PersonFacts::from($request);
        } else {
            $changes = $request->validate(['name_bn' => ['required', 'string', 'max:120']], [
                'name_bn.required' => __('tree.errors.name'), 'name_bn.max' => __('admin.memorial.too_long'),
            ]);
        }
        $request->validate(['gender' => ['nullable', Rule::enum(Gender::class)]]);
        $person->update([...$changes, 'gender' => $request->input('gender')]);

        return redirect()->route('people.show', $person)->with('status', __('tree.saved'));
    }

    public function destroy(Request $request, Person $person, RemovePerson $remove): RedirectResponse
    {
        $this->allow('remove', $person);
        $page = $person->home;
        $remove->handle($person);

        return $page->isFamily($this->user($request))
            ? redirect()->route('memorials.family', $page)->with('status', __('tree.removed'))
            : redirect()->route('my.memorials')->with('status', __('tree.removed'));
    }

    /** "এটি আমি" */
    public function claim(Request $request, Person $person): RedirectResponse
    {
        $this->allow('claim', $person);
        $person->claimFor($this->user($request));

        return redirect()->route('memorials.family', [$person->home, 'person' => $person->slug]);
    }

    /** A mis-tap, or the owner sees that it is someone else. */
    public function unclaim(Person $person): RedirectResponse
    {
        $this->allow('unclaim', $person);
        $person->update(['user_id' => null]);

        return Gate::allows('view', $person) ? redirect()->route('people.show', $person) : redirect()->route('my.memorials');
    }

    /** A link for WhatsApp to join the page as this person. We send nothing ourselves. */
    public function invite(Request $request, Person $person): RedirectResponse
    {
        $this->allow('invite', $person);
        $user = $this->user($request);
        if (! RateLimiter::attempt('family-invite:'.$user->id, FamilyManager::INVITES_PER_HOUR, fn () => true, 3600)) {
            return back()->withErrors(['invite' => __('family.invite_too_many')]);
        }

        return redirect()->route('people.show', $person)
            ->with('invite_url', route('family.join', MemorialInvite::issue($person->home, $user, $person)));
    }

    /** Give the entry a page the user already looks after, which has no tree of its own yet. */
    public function connect(Request $request, Person $person): RedirectResponse
    {
        $this->allow('connectPage', $person);
        $page = $this->freePages($this->user($request))->firstWhere('slug', $request->input('page'));
        if ($page === null) {
            return back()->withErrors(['page' => __('tree.connect_choose')]);
        }
        $this->allow('connectPage', $person, $page);

        DB::transaction(function () use ($person, $page): void {
            Memorial::query()->lockForUpdate()->findOrFail($page->id);
            // The page's own lone entry gives way to the one that is already in this tree.
            Person::query()->where('memorial_id', $page->id)->delete();
            $person->update(['memorial_id' => $page->id, 'is_living' => $page->is_living]);
        });

        return redirect()->route('people.show', $person)->with('status', __('tree.connected'));
    }

    /** Two pages joined by one owner may part again; either page's owner can do it. */
    public function unlink(Person $person, FamilyLink $link): RedirectResponse
    {
        $this->allow('unlink', $person, $link);
        $link->delete();

        return redirect()->route('people.show', $person)->with('status', __('tree.unlinked'));
    }

    private function allow(string $what, Person $person, Memorial|FamilyLink|null $with = null): void
    {
        abort_if(Gate::denies($what, $with === null ? $person : [$person, $with]), 404);
    }

    private function mayWriteFacts(Person $person): bool
    {
        return $person->memorial_id === null && Gate::allows('updateFacts', $person);
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(404);
    }

    /** The page whose family the user is in: where the person was added, or else the person's own. */
    private function pageFor(User $user, Person $person): Memorial
    {
        return ! $person->home->isFamily($user) && $person->memorial?->isFamily($user) === true ? $person->memorial : $person->home;
    }

    /** @return Collection<int, Memorial> */
    private function freePages(User $user): Collection
    {
        return $user->memorials()->whereNull('notable_field')->where('is_living', false)
            ->whereDoesntHave('people', fn ($people) => $people->whereColumn('people.memorial_id', '!=', 'people.home_memorial_id')->orWhereNull('people.memorial_id'))
            ->whereNotIn('id', Person::query()->whereNotNull('memorial_id')
                ->where(fn ($query) => $query->whereColumn('home_memorial_id', '!=', 'memorial_id')
                    ->orWhereIn('id', FamilyLink::query()->select('from_person_id'))->orWhereIn('id', FamilyLink::query()->select('to_person_id')))
                ->select('memorial_id'))
            ->orderBy('name_bn')->get()->toBase();
    }
}
```

Change `app/Livewire/FamilyManager.php`:

```diff
@@ -126,4 +126,10 @@ private function decide(int $id, MemberStatus $status): void
         $memorial->members()->pending()->whereKey($id)
             ->update(['status' => $status, 'decided_by' => Auth::id(), 'decided_at' => now()]);
+
+        if ($status === MemberStatus::Active) {
+            // Invited as someone in the tree: from now on that entry is theirs.
+            MemorialInvite::query()->where('memorial_id', $memorial->id)->where('used_by', $member->user_id)->whereNotNull('person_id')
+                ->latest('used_at')->first()?->person?->claimFor($member->user);
+        }
     }
```

Change `app/Livewire/MemorialEditor.php`:

```diff
@@ -6,5 +6,7 @@
 use App\Livewire\Concerns\MemorialFields;
 use App\Models\Memorial;
+use App\Models\Person;
 use Illuminate\Support\Facades\Auth;
+use Illuminate\Support\Facades\DB;
 use Illuminate\Support\Facades\Gate;
 use Illuminate\Validation\ValidationException;
@@ -34,9 +36,17 @@ class MemorialEditor extends Component
     public bool $isOwnPage = false;
 
-    public function mount(?Memorial $memorial = null, bool $own = false): void
+    /** Someone in the family tree this new page is for. */
+    #[Locked]
+    public ?int $personId = null;
+
+    public function mount(?Memorial $memorial = null, bool $own = false, ?Person $person = null): void
     {
         if ($memorial === null || ! $memorial->exists) {
             Gate::authorize('create', Memorial::class);
             $this->isOwnPage = $this->isLiving = $own;
+            if ($person !== null && $person->exists) {
+                Gate::authorize('makePage', $person);
+                $this->fillFromPerson($person);
+            }
 
             return;
@@ -79,5 +89,12 @@ public function save(): void
         $memorial->fill($fields);
         $memorial->owner_id ??= Auth::id();
-        $memorial->save();
+        DB::transaction(function () use ($memorial): void {
+            $person = $this->personId === null ? null : Person::query()->lockForUpdate()->findOrFail($this->personId);
+            if ($person !== null) {
+                Gate::authorize('makePage', $person);
+            }
+            $memorial->save();
+            $person?->update(['memorial_id' => $memorial->id]);
+        });
 
         session()->flash('status', __('editor.saved'));
@@ -85,4 +102,17 @@ public function save(): void
     }
 
+    private function fillFromPerson(Person $person): void
+    {
+        $this->personId = $person->id;
+        $this->nameBn = $person->name_bn;
+        $this->nameEn = (string) $person->name_en;
+        foreach (['birth', 'death'] as $which) {
+            if ($person->{$which.'_year'} !== null) {
+                $this->{$which.'Precision'} = $person->{$which.'_precision'}->value;
+                $this->{$which.'Value'} = (string) $person->{$which.'_year'};
+            }
+        }
+    }
+
     public function render(): View
     {
```

Change `app/Models/MemorialInvite.php`:

```diff
@@ -58,4 +58,10 @@ public function memorial(): BelongsTo
     }
 
+    /** @return BelongsTo<Person, $this> */
+    public function person(): BelongsTo
+    {
+        return $this->belongsTo(Person::class);
+    }
+
     /** @return BelongsTo<User, $this> */
     public function creator(): BelongsTo
```

Change `app/Models/Person.php`:

```diff
@@ -70,4 +70,14 @@ public static function ofPage(Memorial $memorial): self
     }
 
+    /** Mark this entry as someone's own, unless it is taken or they are in this page's tree already. */
+    public function claimFor(User $user): void
+    {
+        self::query()->whereKey($this->id)->whereNull('user_id')->where('is_living', true)->whereNull('memorial_id')
+            ->whereNotExists(fn ($taken) => $taken->from('people as other')
+                ->where('other.home_memorial_id', $this->home_memorial_id)->where('other.user_id', $user->id))
+            ->update(['user_id' => $user->id]);
+        $this->refresh();
+    }
+
     /** Are they the person their home page is about? */
     public function isRoot(): bool
```

Change `app/Policies/PersonPolicy.php`:

```diff
@@ -3,4 +3,5 @@
 namespace App\Policies;
 
+use App\Models\FamilyLink;
 use App\Models\Memorial;
 use App\Models\Person;
@@ -49,4 +50,19 @@ public function claim(User $user, Person $person): bool
     }
 
+    /** Take "এটি আমি" back: the person, or the owner who sees it is someone else. Not on an own page. */
+    public function unclaim(User $user, Person $person): bool
+    {
+        return $person->user_id !== null && $person->memorial_id === null
+            && ($person->user_id === $user->id || $person->home->owner_id === $user->id);
+    }
+
+    /** Undo the joining of two pages: the owner of either. */
+    public function unlink(User $user, Person $person, FamilyLink $link): bool
+    {
+        return in_array($person->id, [$link->from_person_id, $link->to_person_id], true)
+            && $link->from->home_memorial_id !== $link->to->home_memorial_id
+            && in_array($user->id, [$link->from->home->owner_id, $link->to->home->owner_id], true);
+    }
+
     /** Send a link to join as this person. */
     public function invite(User $user, Person $person): bool
```

Change `routes/web.php`:

```diff
@@ -21,4 +21,5 @@
 use App\Http\Controllers\PageOfferController;
 use App\Http\Controllers\PageRequestController;
+use App\Http\Controllers\PersonController;
 use App\Http\Controllers\SearchController;
 use App\Http\Middleware\FamilyTreeOn;
@@ -51,4 +52,15 @@
     });
 });
+Route::middleware([FamilyTreeOn::class, 'auth'])->controller(PersonController::class)->prefix('/my/family/{person}')->name('people.')->group(function () {
+    Route::get('/', 'show')->name('show');
+    Route::get('/edit', 'edit')->name('edit');
+    Route::put('/', 'update')->name('update');
+    Route::delete('/', 'destroy')->name('destroy');
+    Route::post('/me', 'claim')->name('claim');
+    Route::delete('/me', 'unclaim')->name('unclaim');
+    Route::post('/invite', 'invite')->middleware('throttle:10,1')->name('invite');
+    Route::post('/page', 'connect')->name('connect');
+    Route::delete('/links/{link}', 'unlink')->name('unlink');
+});
 // An invitation to join a page's family, opened from WhatsApp.
 Route::get('/join/{token}', [JoinController::class, 'invited'])->middleware('throttle:30,1')->name('family.join');
```


- [ ] **Step 4: Write the words**

Change `lang/bn/tree.php`:

```diff
@@ -43,4 +43,35 @@
     'own_page_none' => 'না, নতুন নাম লিখব',
     'save_add' => 'গাছে যোগ করুন',
+    'open_person' => 'তাঁর কথা',
+    'no_page' => 'তাঁর স্মৃতির পাতা এখনো নেই। ছবি বা জীবনের কথা থাকলে একটি পাতা তৈরি করুন।',
+    'make_page' => 'স্মৃতির পাতা তৈরি করুন',
+    'edit' => 'নাম বা সাল ঠিক করুন',
+    'gender' => 'তিনি',
+    'male' => 'পুরুষ',
+    'female' => 'নারী',
+    'gender_unknown' => 'জানা নেই',
+    'save' => 'সংরক্ষণ করুন',
+    'saved' => 'ঠিক করা হয়েছে।',
+    'remove' => 'গাছ থেকে সরান',
+    'remove_me' => 'আমাকে গাছ থেকে সরান',
+    'remove_confirm' => 'তাঁর সাথে :count জনের সম্পর্ক মুছে যাবে। সেই মানুষেরা গাছে থেকে যাবেন। সরাবেন?',
+    'remove_page' => 'তাঁর স্মৃতির পাতা থেকে যাবে।',
+    'removed' => 'গাছ থেকে সরানো হয়েছে।',
+    'claim' => 'এটি আমি',
+    'unclaim' => 'এটি আমি নই',
+    'unclaim_owner' => 'ভুল মানুষ এটিকে নিজের বলেছেন',
+    'claimed' => 'তিনি নিজে এই পরিবারে আছেন।',
+    'invite' => 'WhatsApp-এ ডাকুন',
+    'invite_note' => 'যোগ দিলে গাছে তাঁর জায়গাটি তাঁর নিজের হবে, আর তিনি নিজের দিকের মানুষদের যোগ করতে পারবেন।',
+    'connect' => 'আগের পাতার সাথে যুক্ত করুন',
+    'connect_choose' => 'আপনার একটি পাতা বেছে নিন।',
+    'connect_button' => 'যুক্ত করুন',
+    'connected' => 'পাতাটি যুক্ত হয়েছে।',
+    'back' => 'গাছে ফিরে যান',
+    'other_pages' => 'অন্য পাতার সাথে সম্পর্ক',
+    'another_page' => 'অন্য একটি পাতার মানুষ',
+    'unlink' => 'আলাদা করুন',
+    'unlink_confirm' => 'দুটি পাতার গাছ আলাদা হয়ে যাবে। কেউ মুছে যাবেন না। আলাদা করবেন?',
+    'unlinked' => 'গাছ দুটি আলাদা হয়েছে।',
     'errors' => [
         'self' => 'নিজের সাথে নিজের সম্পর্ক হয় না।',
```

Change `lang/en/tree.php`:

```diff
@@ -43,4 +43,35 @@
     'own_page_none' => 'No, I will write a new name',
     'save_add' => 'Add to the tree',
+    'open_person' => 'About them',
+    'no_page' => 'They have no memorial page yet. If you have photos or stories, make one.',
+    'make_page' => 'Make a memorial page',
+    'edit' => 'Correct the name or years',
+    'gender' => 'They are',
+    'male' => 'A man',
+    'female' => 'A woman',
+    'gender_unknown' => 'Not known',
+    'save' => 'Save',
+    'saved' => 'Corrected.',
+    'remove' => 'Remove from the tree',
+    'remove_me' => 'Take me out of the tree',
+    'remove_confirm' => 'Their links to :count people will be removed. Those people stay in the tree. Remove them?',
+    'remove_page' => 'Their memorial page stays.',
+    'removed' => 'Removed from the tree.',
+    'claim' => 'This is me',
+    'unclaim' => 'This is not me',
+    'unclaim_owner' => 'The wrong person said this is them',
+    'claimed' => 'They are in this family themselves.',
+    'invite' => 'Invite on WhatsApp',
+    'invite_note' => 'When they join, this place in the tree becomes their own, and they can add the people on their side.',
+    'connect' => 'Connect a page you already have',
+    'connect_choose' => 'Choose one of your pages.',
+    'connect_button' => 'Connect',
+    'connected' => 'The page is connected.',
+    'back' => 'Back to the tree',
+    'other_pages' => 'Links to another page',
+    'another_page' => 'Someone from another page',
+    'unlink' => 'Separate',
+    'unlink_confirm' => 'The two trees will be separate again. Nobody is deleted. Separate them?',
+    'unlinked' => 'The two trees are separate.',
     'errors' => [
         'self' => 'Nobody can be their own relative.',
```


- [ ] **Step 5: Write the pages**

Change `resources/views/components/tree/person.blade.php`:

```diff
@@ -4,5 +4,5 @@
     $shown = $tree->shown($person);
     $isYou = $tree->you?->is($person) ?? false;
-    $href = $middle ? $tree->pageUrl($person) : $tree->url('memorials.family', ['person' => $person->slug]);
+    $href = $middle ? ($tree->pageUrl($person) ?? ($tree->isInFamilyOf($person) ? route('people.show', $person) : null)) : $tree->url('memorials.family', ['person' => $person->slug]);
     $state = $tree->pageOf($person) ? 'tree.state_page' : ($shown->is_living ? 'tree.state_living' : 'tree.state_name');
 @endphp
@@ -14,5 +14,5 @@
         <x-life-years :memorial="$shown" class="block text-label leading-[1.5]" />
         <span class="sr-only">{{ __($state) }}</span>
-        @if ($middle && $href)<span class="mt-1 block text-meta underline underline-offset-4">{{ __('tree.open_page') }}</span>@endif
+        @if ($middle && $href)<span class="mt-1 block text-meta underline underline-offset-4">{{ __($tree->pageUrl($person) ? 'tree.open_page' : 'tree.open_person') }}</span>@endif
     </span>
 </{{ $href ? 'a' : 'div' }}>
```

Change `resources/views/memorial-editor.blade.php`:

```diff
@@ -11,5 +11,5 @@
 
             <div class="glass sheet flex flex-col gap-6">
-                <livewire:memorial-editor :memorial="$memorial" :own="$own" />
+                <livewire:memorial-editor :memorial="$memorial" :own="$own" :person="$person ?? null" />
 
                 @if ($memorial)
```

Create `resources/views/tree/edit.blade.php`:

```blade
@php($pill = 'flex min-h-12 cursor-pointer items-center justify-center rounded-full border border-field bg-surface-raised px-2 text-ui text-ink has-checked:border-sage has-checked:bg-sage has-checked:text-surface-raised has-focus-visible:outline-2 has-focus-visible:outline-gold')
<x-layouts.app :title="__('tree.edit')" :noindex="true" mood="still">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <h1 class="text-center font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __('tree.edit') }}</h1>
            <form method="POST" action="{{ route('people.update', $person) }}" novalidate class="glass sheet group flex flex-col gap-5">
                @csrf
                @method('PUT')
                @if ($person->memorial_id === null)
                    @include('tree.facts', ['person' => $person, 'facts' => $facts])
                @endif
                <fieldset class="flex min-w-0 flex-col">
                    <legend class="mb-2 text-label font-medium text-ink">{{ __('tree.gender') }}</legend>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach (['male' => 'tree.male', 'female' => 'tree.female', '' => 'tree.gender_unknown'] as $value => $text)
                            <label class="{{ $pill }}"><input type="radio" name="gender" value="{{ $value }}" class="sr-only" @checked(old('gender', (string) $person->gender?->value) === $value)>{{ __($text) }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <button type="submit" class="inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark">{{ __('tree.save') }}</button>
                <a href="{{ route('people.show', $person) }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('family.back') }}</a>
            </form>
        </div>
    </div>
</x-layouts.app>
```

Create `resources/views/tree/person.blade.php`:

```blade
@php
    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $outline = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid bg-surface-raised px-6 text-center text-ui font-medium text-sage hover:bg-sage-tint';
    $quiet = 'inline-flex min-h-11 cursor-pointer items-center text-ui text-muted underline underline-offset-4 hover:text-ink';
    $row = 'flex min-h-14 items-center justify-between gap-3 border-t border-line py-2 font-medium text-ink first:border-t-0';
    $shown = $tree->shown($person);
    $isMe = $person->user_id === auth()->id();
@endphp
<x-layouts.app :title="$shown->name" :noindex="true" mood="still">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            @if (session('status'))
                <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ session('status') }}</p>
            @endif
            <div class="flex flex-col items-center gap-2 text-center">
                <x-tree.badge :tree="$tree" :person="$person" middle />
                <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ $shown->name }}</h1>
                <p class="leading-[1.7]">{{ $label }} <x-life-years :memorial="$shown" :class="$label === '' ? '' : 'before:content-[\'·_\']'" /></p>
            </div>

            @if (session('invite_url'))
                @php($text = __('family.invite_message', ['name' => $person->home->name]))
                <div class="glass sheet flex flex-col gap-4">
                    <p class="rounded-card bg-sage-tint p-4 leading-[1.7] break-words">{{ $text }}<br><span class="text-sage">{{ session('invite_url') }}</span></p>
                    <a href="https://wa.me/?text={{ rawurlencode($text.' '.session('invite_url')) }}" target="_blank" rel="noopener noreferrer" class="{{ $main }}">{{ __('family.invite_send') }}</a>
                    <ul class="flex list-disc flex-col gap-2 pl-5 text-meta leading-[1.7]">
                        @foreach (__('family.invite_facts') as $fact)
                            <li>{{ $fact }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="glass sheet flex flex-col gap-4">
                @if ($pageUrl = $tree->pageUrl($person))
                    <a href="{{ $pageUrl }}" class="{{ $main }}">{{ __('tree.open_page') }}</a>
                @endif
                @can('makePage', $person)
                    <p class="leading-[1.7]">{{ __('tree.no_page') }}</p>
                    <a href="{{ route('memorials.create', ['person' => $person->slug]) }}" class="{{ $main }}">{{ __('tree.make_page') }}</a>
                @endcan
                @can('claim', $person)
                    <form method="POST" action="{{ route('people.claim', $person) }}">@csrf<button type="submit" class="{{ $main }}">{{ __('tree.claim') }}</button></form>
                @endcan
                @can('invite', $person)
                    <form method="POST" action="{{ route('people.invite', $person) }}" class="flex flex-col gap-2">
                        @csrf
                        <button type="submit" class="{{ $outline }}">{{ __('tree.invite') }}</button>
                        <p class="text-meta leading-[1.6] text-muted">{{ __('tree.invite_note') }}</p>
                        @error('invite') <p role="alert" class="text-meta text-gold">{{ $message }}</p> @enderror
                    </form>
                @endcan
                @if ($person->user_id !== null && ! $isMe)
                    <p class="leading-[1.7]">{{ __('tree.claimed') }}</p>
                @endif
                @can('unclaim', $person)
                    <form method="POST" action="{{ route('people.unclaim', $person) }}">@csrf @method('DELETE')<button type="submit" class="{{ $quiet }}">{{ __($isMe ? 'tree.unclaim' : 'tree.unclaim_owner') }}</button></form>
                @endcan

                <div class="flex flex-col">
                    @if ($tree->isFamily())
                        <a href="{{ route('memorials.family.add', [$tree->page, 'to' => $person->slug]) }}" class="{{ $row }}">{{ __('tree.add') }}<x-icon name="chevron-right" class="size-5 text-sage" /></a>
                    @endif
                    @can('update', $person)
                        <a href="{{ route('people.edit', $person) }}" class="{{ $row }}">{{ __('tree.edit') }}<x-icon name="chevron-right" class="size-5 text-sage" /></a>
                    @endcan
                </div>
                @if ($pages->isNotEmpty())
                    <form method="POST" action="{{ route('people.connect', $person) }}" class="flex flex-col gap-2 border-t border-line pt-4">
                        @csrf
                        <label for="connect-page" class="font-medium text-ink">{{ __('tree.connect') }}</label>
                        <select id="connect-page" name="page" class="h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink">
                            @foreach ($pages as $page)
                                <option value="{{ $page->slug }}">{{ $page->name }}</option>
                            @endforeach
                        </select>
                        @error('page') <p role="alert" class="text-meta text-gold">{{ $message }}</p> @enderror
                        <button type="submit" class="{{ $outline }}">{{ __('tree.connect_button') }}</button>
                    </form>
                @endif
                @if ($otherPages->isNotEmpty())
                    <div class="flex flex-col gap-1 border-t border-line pt-4">
                        <p class="font-medium text-ink">{{ __('tree.other_pages') }}</p>
                        @foreach ($otherPages as $link)
                            @php($other = $link->from_person_id === $person->id ? $link->to : $link->from)
                            <form method="POST" action="{{ route('people.unlink', [$person, $link]) }}" onsubmit="return confirm({{ Js::from(__('tree.unlink_confirm')) }})" class="flex items-center justify-between gap-3">
                                @csrf
                                @method('DELETE')
                                {{-- A page that has moved to someone else may be hidden from this owner now. --}}
                                <span>{{ $tree->people->has($other->id) ? $tree->shown($other)->name : __('tree.another_page') }}</span>
                                <button type="submit" class="{{ $quiet }}">{{ __('tree.unlink') }}</button>
                            </form>
                        @endforeach
                    </div>
                @endif
            </div>

            @can('remove', $person)
                @php($warning = __('tree.remove_confirm', ['count' => App\Support\Numerals::localize($linkCount, app()->getLocale())]).($person->memorial_id ? ' '.__('tree.remove_page') : ''))
                <form method="POST" action="{{ route('people.destroy', $person) }}" onsubmit="return confirm({{ Js::from($warning) }})" class="flex flex-col items-center gap-1">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="{{ $quiet }}">{{ __($isMe ? 'tree.remove_me' : 'tree.remove') }}</button>
                </form>
            @endcan
            @if ($tree->isFamily())
                <a href="{{ route('memorials.family', [$tree->page, 'person' => $person->slug]) }}" class="{{ $outline }}">{{ __('tree.back') }}</a>
            @endif
        </div>
    </div>
</x-layouts.app>
```

- [ ] **Step 6: Also**

Also run what this touches: `php artisan test --compact --filter='FamilyMemorialTest|JoinByInviteTest|FamilyRequestTest'`.

- [ ] **Step 7: See it pass, check everything**

Run at the same time:

```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact --parallel --processes=3
vendor/bin/phpstan analyse
```

Expected: all pass, 0 errors.

- [ ] **Step 8: Commit, tick the task in `.scratch/roadmap.md`, report and stop**

```bash
git add -A
git commit -m "feat: a page for each person in the tree" -m "Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>"
```

---

### Task 8: The whole tree

**Files:**
- Create: `app/Support/TreeLayout.php`, `resources/views/tree/nested.blade.php`, `resources/views/tree/whole.blade.php`
- Modify: `app/Http/Controllers/FamilyTreeController.php`, `lang/bn/tree.php`, `lang/en/tree.php`, `resources/css/scene.css`, `resources/js/app.js`, `resources/views/tree/show.blade.php`, `routes/web.php`
- Test: `tests/Feature/WholeTreeTest.php`

**Interfaces:**
- Consumes: `FamilyTree`, `labels()`, `<x-tree.badge>`.
- Produces: `new TreeLayout(FamilyTree $tree, Person $middle)`: plain numbers for cards and lines, `count(): int`, `xOf(Person): int`
- Produces: route `memorials.family.tree`; view `tree.nested`, the same relations as a list for screen readers

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/WholeTreeTest.php`:

```php
<?php

use App\Enums\LinkType;
use App\Models\Memorial;
use App\Models\Person;
use App\Support\FamilyTree;
use App\Support\TreeLayout;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\get;

beforeEach(fn () => config()->set('features.family_tree', true));

function layoutOf(Memorial $page): TreeLayout
{
    $tree = FamilyTree::open($page, null);

    return new TreeLayout($tree, $tree->root ?? throw new RuntimeException('no tree'));
}

/** Every card in its own place, and everyone drawn exactly once. */
function expectTidy(TreeLayout $layout): void
{
    $places = array_map(fn (array $card): string => $card['x'].' '.$card['y'], $layout->cards);
    expect(count(array_unique($places)))->toBe(count($places));
    foreach (collect($layout->cards)->groupBy('y') as $row) {
        $xs = $row->pluck('x')->sort()->values();
        for ($i = 1; $i < $xs->count(); $i++) {
            expect($xs[$i] - $xs[$i - 1])->toBeGreaterThanOrEqual(TreeLayout::COLUMN);
        }
        expect($xs->first())->toBeGreaterThanOrEqual(TreeLayout::COLUMN / 2)
            ->and($xs->last())->toBeLessThanOrEqual($layout->width - TreeLayout::COLUMN / 2);
    }
    $drawn = collect($layout->cards)->where('pointer', false)->map(fn (array $card): int => $card['person']->id);
    expect($drawn->duplicates()->all())->toBe([])->and($layout->count())->toBe($drawn->count());
}

it('draws one person alone', function () {
    $page = Memorial::factory()->create();
    Person::ofPage($page);

    $layout = layoutOf($page);
    expectTidy($layout);
    expect($layout->cards)->toHaveCount(1)->and($layout->branches)->toBe([])->and($layout->generations)->toBe(1);
});

it('starts from the oldest ancestor on the father\'s side', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    [$father, $grandfather] = [relativeOn($page), relativeOn($page)];
    $mother = relativeOn($page, ['gender' => 'female']);
    $mothersFather = relativeOn($page);
    foreach ([[$father, $root], [$mother, $root], [$grandfather, $father], [$mothersFather, $mother]] as [$parent, $child]) {
        linkUp(LinkType::ParentOf, $parent, $child);
    }
    linkUp(LinkType::SpouseOf, $father, $mother);

    $layout = layoutOf($page);
    expectTidy($layout);
    $drawn = collect($layout->cards)->keyBy(fn (array $card) => $card['person']->id);
    expect($drawn->keys()->sort()->values()->all())->toBe([$root->id, $father->id, $grandfather->id, $mother->id])
        ->and($drawn[$grandfather->id]['y'])->toBe(0)
        ->and($layout->generations)->toBe(3)
        // Her own parents are one tap away.
        ->and($drawn[$mother->id]['family'])->toBeTrue()
        ->and($drawn[$father->id]['family'])->toBeFalse();
});

it('gives each of two spouses their own children', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    [$first, $second, $a, $b, $c] = [relativeOn($page), relativeOn($page), relativeOn($page), relativeOn($page), relativeOn($page)];
    linkUp(LinkType::SpouseOf, $root, $first);
    linkUp(LinkType::SpouseOf, $root, $second);
    foreach ([[$root, $a], [$first, $a], [$root, $b], [$second, $b], [$root, $c]] as [$parent, $child]) {
        linkUp(LinkType::ParentOf, $parent, $child);
    }

    $layout = layoutOf($page);
    expectTidy($layout);
    $x = collect($layout->cards)->mapWithKeys(fn (array $card) => [$card['person']->id => $card['x']]);
    expect($x[$first->id])->toBeLessThan($x[$root->id])
        ->and($x[$root->id])->toBeLessThan($x[$second->id])
        ->and($x[$a->id])->toBeLessThan($x[$c->id])
        ->and($x[$c->id])->toBeLessThan($x[$b->id]);
});

it('draws married cousins once, with a card that points to them', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    [$one, $two, $he, $she, $child] = [relativeOn($page), relativeOn($page), relativeOn($page), relativeOn($page, ['gender' => 'female']), relativeOn($page)];
    foreach ([[$root, $one], [$root, $two], [$one, $he], [$two, $she], [$he, $child], [$she, $child]] as [$parent, $to]) {
        linkUp(LinkType::ParentOf, $parent, $to);
    }
    linkUp(LinkType::SpouseOf, $he, $she);

    $layout = layoutOf($page);
    expectTidy($layout);
    $pointers = collect($layout->cards)->where('pointer', true);
    expect($pointers)->toHaveCount(1)
        ->and($pointers->first()['person']->id)->toBe($she->id)
        ->and($layout->count())->toBe(6);
});

it('ends even if the links go round in a circle', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    $other = relativeOn($page);
    linkUp(LinkType::ParentOf, $root, $other);
    linkUp(LinkType::ParentOf, $other, $root);

    expect(layoutOf($page)->count())->toBe(2);
});

it('shows a stranger the drawing without the living', function () {
    $page = Memorial::factory()->create(['name_bn' => 'আব্দুল মালেক']);
    $root = Person::ofPage($page);
    linkUp(LinkType::ParentOf, $root, relativeOn($page, ['name_bn' => 'হাসান মাহমুদ']));
    linkUp(LinkType::ParentOf, $root, $kamal = relativeOn($page, ['name_bn' => 'কামাল হোসেন', 'is_living' => true]));

    get(route('memorials.family.tree', $page))->assertOk()
        ->assertSee('হাসান মাহমুদ')->assertSee('২ প্রজন্মের ২ জন')
        ->assertDontSee('কামাল')->assertDontSee($kamal->slug)->assertDontSee(__('tree.state_living'));
    get(route('memorials.family.tree', [$page, 'person' => $kamal->slug]))->assertNotFound();
});

it('draws 500 people over many generations in under 20 queries', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    $rows = Person::factory()->count(499)->make(['home_memorial_id' => $page->id])
        ->map(fn (Person $person, int $i) => $person->getAttributes() + ['slug' => sprintf('slug%022d', $i), 'created_at' => now(), 'updated_at' => now()]);
    Person::query()->insert($rows->all());
    $ids = Person::query()->orderBy('id')->pluck('id');
    // Everyone has up to three children.
    DB::table('family_links')->insert($ids->skip(1)->map(fn (int $id, int $i) => [
        'type' => 'parent_of', 'from_person_id' => $ids[intdiv($i - 1, 3)], 'to_person_id' => $id, 'approved_at' => now(),
    ])->values()->all());
    DB::enableQueryLog();

    $response = get(route('memorials.family.tree', $page))->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThan(20)
        ->and(substr_count((string) $response->getContent(), 'id="p-'))->toBe(500);
    expectTidy(layoutOf($page));
});
```

- [ ] **Step 2: See it fail**

Run: `php artisan test --compact --filter=WholeTreeTest`
Expected: FAIL, class "App\Support\TreeLayout" not found.

- [ ] **Step 3: Write the layout and the route**

Change `app/Http/Controllers/FamilyTreeController.php`:

```diff
@@ -11,4 +11,5 @@
 use App\Support\FamilyTree;
 use App\Support\PersonFacts;
+use App\Support\TreeLayout;
 use Illuminate\Contracts\View\View;
 use Illuminate\Http\RedirectResponse;
@@ -37,4 +38,19 @@ public function show(Request $request, Memorial $memorial): View
     }
 
+    /** Everyone from the oldest known ancestor down. */
+    public function whole(Request $request, Memorial $memorial): View
+    {
+        $tree = $this->tree($request, $memorial);
+        $middle = $this->person($request, $tree, 'person');
+
+        return view('tree.whole', [
+            'tree' => $tree,
+            'middle' => $middle,
+            'layout' => new TreeLayout($tree, $middle),
+            'labels' => $tree->labels($middle),
+            'canAdd' => $this->homeFor($tree, $middle) !== null,
+        ]);
+    }
+
     public function add(Request $request, Memorial $memorial): View
     {
```

Create `app/Support/TreeLayout.php`:

```php
<?php

namespace App\Support;

use App\Models\Person;

/**
 * Where everyone stands in the drawing of the whole tree. It starts from the oldest known
 * ancestor of the person in the middle (by the father where known) and goes down. Every branch
 * has a strip of the width to itself, so nothing overlaps. Nobody is drawn twice: a second
 * place, as when cousins marry, holds a small card that points to the first.
 *
 * Numbers only; the view draws them.
 */
class TreeLayout
{
    /** One person's column and one generation's row, in pixels. */
    public const COLUMN = 196;

    public const ROW = 400;

    /** How far below the top of a row the couple's line runs, and where the branches part. */
    public const LINE = 135;

    public const FORK = 364;

    /** @var list<array{person: Person, x: int, y: int, pointer: bool, family: bool}> x is the middle of the card; family: their own parents are not drawn */
    public array $cards = [];

    /** @var list<array{path: string, leaf: array{0: int, 1: int}|null}> */
    public array $branches = [];

    /** @var list<array<string, mixed>> the same people as a nested list */
    public array $nested = [];

    public int $width;

    public int $height;

    public int $generations = 0;

    /** @var array<int, true> */
    private array $drawn = [];

    public function __construct(private FamilyTree $tree, private Person $middle)
    {
        $top = $this->top($middle);
        $block = $this->measure($top);
        $this->place($block, 0, 0);
        $this->nested = [$this->listed($block)];
        $this->width = $block['width'];
        $this->height = $this->generations * self::ROW;
    }

    /** How many different people are drawn. */
    public function count(): int
    {
        return count($this->drawn);
    }

    /** Where someone stands, for scrolling them into view. */
    public function xOf(Person $person): int
    {
        foreach ($this->cards as $card) {
            if ($card['person']->id === $person->id && ! $card['pointer']) {
                return $card['x'];
            }
        }

        return intdiv($this->width, 2);
    }

    private function top(Person $person): Person
    {
        $seen = [];
        while (! isset($seen[$person->id])) {
            $seen[$person->id] = true;
            $person = $this->tree->parentsOf($person)->first() ?? $person;
        }

        return $person;
    }

    /**
     * A person with their partners and everyone below, and how wide that is.
     *
     * @return array{person: Person, pointer: bool, row: list<Person>, at: int, groups: list<array{partner: Person|null, children: list<array<string, mixed>>}>, width: int}
     */
    private function measure(Person $person): array
    {
        if (isset($this->drawn[$person->id])) {
            return ['person' => $person, 'pointer' => true, 'row' => [$person], 'at' => 0, 'groups' => [], 'width' => self::COLUMN];
        }
        $this->drawn[$person->id] = true;

        // Someone already drawn elsewhere is not drawn again beside this person.
        $partners = $this->tree->partnersOf($person)->reject(fn (Person $partner): bool => isset($this->drawn[$partner->id]))->values()->all();
        foreach ($partners as $partner) {
            $this->drawn[$partner->id] = true;
        }

        // With two or more partners the person stands between the first and the others.
        $row = count($partners) > 1 ? [$partners[0], $person, ...array_slice($partners, 1)] : [$person, ...$partners];
        $children = $this->tree->childrenOf($person);
        $groups = [];
        foreach ([...(count($partners) > 1 ? [$partners[0], null, ...array_slice($partners, 1)] : [null, ...$partners])] as $partner) {
            $theirs = $children->filter(fn (Person $child): bool => $partner === null
                ? $this->tree->parentsOf($child)->whereIn('id', array_map(fn (Person $known): int => $known->id, $partners))->isEmpty()
                : $this->tree->parentsOf($child)->contains('id', $partner->id));
            if ($theirs->isNotEmpty()) {
                $groups[] = ['partner' => $partner, 'children' => array_values($theirs->map(fn (Person $child): array => $this->measure($child))->all())];
            }
        }

        $below = array_sum(array_map(fn (array $group): int => (int) array_sum(array_column($group['children'], 'width')), $groups));

        return [
            'person' => $person, 'pointer' => false, 'row' => $row, 'at' => (int) array_search($person, $row, true),
            'groups' => $groups, 'width' => max(count($row) * self::COLUMN, $below),
        ];
    }

    /**
     * @param  array<string, mixed>  $block
     * @return int the middle of the block's own person
     */
    private function place(array $block, int $left, int $generation): int
    {
        $this->generations = max($this->generations, $generation + 1);
        $y = $generation * self::ROW;
        $start = $left + intdiv($block['width'] - count($block['row']) * self::COLUMN, 2) + intdiv(self::COLUMN, 2);
        $xs = [];
        foreach ($block['row'] as $i => $person) {
            $xs[$person->id] = $start + $i * self::COLUMN;
            $this->cards[] = ['person' => $person, 'x' => $xs[$person->id], 'y' => $y, 'pointer' => $block['pointer'],
                'family' => $i !== $block['at'] && $this->tree->parentsOf($person)->isNotEmpty()];
        }

        $own = $xs[$block['person']->id];
        $line = $y + self::LINE;
        // The line of each couple, with a pair of leaves only when they are spouses.
        foreach ($block['row'] as $i => $partner) {
            if ($i !== $block['at']) {
                $this->branches[] = [
                    'path' => "M$own {$line}H{$xs[$partner->id]}",
                    'leaf' => $this->tree->areSpouses($block['person'], $partner) ? [$this->stem($xs[$partner->id], $own), $line] : null,
                ];
            }
        }

        $below = array_sum(array_map(fn (array $group): int => (int) array_sum(array_column($group['children'], 'width')), $block['groups']));
        $at = $left + intdiv($block['width'] - $below, 2);
        foreach ($block['groups'] as $group) {
            $stem = $group['partner'] === null ? $own : $this->stem($xs[$group['partner']->id], $own);
            $fork = $y + self::FORK;
            // From a couple's line, or from under one person's card.
            $this->branches[] = ['path' => "M$stem ".($group['partner'] === null ? $fork - 24 : $line)."V$fork", 'leaf' => null];
            foreach ($group['children'] as $child) {
                $x = $this->place($child, $at, $generation + 1);
                $end = $y + self::ROW + $this->topOf($child);
                $this->branches[] = ['path' => "M$stem {$fork}Q$x $fork $x $end", 'leaf' => null];
                $at += $child['width'];
            }
        }

        return $own;
    }

    /**
     * Where a card's picture begins: an arch is taller than a leaf, and the middle one the tallest.
     *
     * @param  array<string, mixed>  $block
     */
    private function topOf(array $block): int
    {
        return match (true) {
            $block['pointer'] => 20,
            $this->tree->pageOf($block['person']) === null => 100,
            $block['person']->is($this->middle) => 8,
            default => 50,
        };
    }

    /** The middle of the gap beside a partner, on the side of the person they belong to. */
    private function stem(int $partner, int $own): int
    {
        return $partner + ($partner < $own ? 1 : -1) * intdiv(self::COLUMN, 2);
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function listed(array $block): array
    {
        return [
            'person' => $block['person'],
            'partners' => array_values(array_filter($block['row'], fn (Person $person): bool => $person->id !== $block['person']->id)),
            'children' => array_merge(...array_map(fn (array $group): array => array_map($this->listed(...), $group['children']), $block['groups'])),
        ];
    }
}
```

Change `routes/web.php`:

```diff
@@ -45,4 +45,5 @@
 Route::middleware(FamilyTreeOn::class)->controller(FamilyTreeController::class)->group(function () {
     Route::get('/m/{memorial}/family', 'show')->name('memorials.family');
+    Route::get('/m/{memorial}/family/tree', 'whole')->name('memorials.family.tree');
     Route::middleware('auth')->group(function () {
         Route::get('/m/{memorial}/family/add', 'add')->name('memorials.family.add');
```


- [ ] **Step 4: Write the words**

Change `lang/bn/tree.php`:

```diff
@@ -74,4 +74,11 @@
     'unlink_confirm' => 'দুটি পাতার গাছ আলাদা হয়ে যাবে। কেউ মুছে যাবেন না। আলাদা করবেন?',
     'unlinked' => 'গাছ দুটি আলাদা হয়েছে।',
+    'whole' => 'পুরো গাছ দেখুন',
+    'whole_title' => ':of বংশলতিকা',
+    'whole_count' => ':generations প্রজন্মের :count জন। কারও নাম ছুঁলে তাঁর কথা খুলবে।',
+    'close_only' => 'শুধু কাছের পরিবার',
+    'elsewhere' => 'গাছের অন্য জায়গায় আছেন',
+    'their_family' => 'তাঁর পরিবার',
+    'as_list' => 'তালিকা হিসেবে দেখুন',
     'errors' => [
         'self' => 'নিজের সাথে নিজের সম্পর্ক হয় না।',
```

Change `lang/en/tree.php`:

```diff
@@ -74,4 +74,11 @@
     'unlink_confirm' => 'The two trees will be separate again. Nobody is deleted. Separate them?',
     'unlinked' => 'The two trees are separate.',
+    'whole' => 'See the whole tree',
+    'whole_title' => ':of family tree',
+    'whole_count' => ':count people in :generations generations. Tap a name to see more.',
+    'close_only' => 'Close family only',
+    'elsewhere' => 'Shown elsewhere in the tree',
+    'their_family' => 'Their family',
+    'as_list' => 'See as a list',
     'errors' => [
         'self' => 'Nobody can be their own relative.',
```


- [ ] **Step 5: Write the look and the page**

Change `resources/css/scene.css`:

```diff
@@ -148,4 +148,12 @@ .tree-badge.is-living { border: 2px solid var(--link); border-radius: 50%; backg
 .tree-badge.is-empty { border: 2px dashed var(--link); border-radius: 50%; background: var(--solid); color: var(--link); }
 .tree-badge.is-row { width: 42px; height: 42px; font-size: 17px; }
+/* The key above the whole tree, and its cards: badges end where the couple's line passes. */
+.tree-badge.is-key { width: 24px; height: 24px; box-shadow: none; }
+.tree-badge.is-page { border-radius: 50% 50% 0 0; background: color-mix(in srgb, var(--lf) 45%, var(--tint)); }
+/* TreeLayout::LINE and topOf() count on these 176 pixels. */
+.tree-card { display: grid; grid-template: 176px auto / minmax(0, 1fr); justify-items: center; gap: 0; }
+.tree-card > :first-child { align-self: end; margin-bottom: 8px; }
+.tree-card > .tree-plate { align-self: start; }
+.tree-leaves { fill: var(--lf); stroke: none; }
 .arch.arch-tree { width: 82px; margin: 14px 20px 14px; }
 .arch.arch-tree.is-middle { width: 118px; margin: 16px 26px 18px; }
```

Change `resources/js/app.js`:

```diff
@@ -4,4 +4,9 @@ import mediaUpload from './media-upload.js';
 import claimUpload from './claim-upload.js';
 
+/* The whole tree is often wider than the screen: start with the person in the middle in view. */
+document.querySelectorAll('[data-tree-middle]').forEach((box) => {
+    box.scrollLeft = Number(box.dataset.treeMiddle) - box.clientWidth / 2;
+});
+
 /* Alpine ships inside Livewire; register before it starts. */
 document.addEventListener('alpine:init', () => {
```

Create `resources/views/tree/nested.blade.php`:

```blade
<ul class="flex flex-col gap-1 pl-4">
    @foreach ($items as $item)
        <li class="list-disc">
            @foreach ([$item['person'], ...$item['partners']] as $one)
                @if (! $loop->first) + @endif
                <a href="{{ $tree->url('memorials.family', ['person' => $one->slug]) }}" class="inline-flex min-h-11 items-center text-ink underline decoration-line underline-offset-4">{{ $tree->shown($one)->name }}</a>
                <span class="text-meta text-muted">{{ $labels[$one->id] }}</span>
            @endforeach
            @if ($item['children'] !== [])
                @include('tree.nested', ['items' => $item['children']])
            @endif
        </li>
    @endforeach
</ul>
```

Change `resources/views/tree/show.blade.php`:

```diff
@@ -126,4 +126,7 @@
                     <a href="{{ $tree->url('memorials.family.add', ['to' => $middle->slug]) }}" rel="nofollow" class="{{ $main }}">{{ __('tree.add') }}</a>
                 @endif
+                @unless ($isAlone)
+                    <a href="{{ $tree->url('memorials.family.tree', ['person' => $middle->slug]) }}" class="{{ $outline }}">{{ __('tree.whole') }}</a>
+                @endunless
                 <a href="{{ $tree->url('memorials.show') }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('tree.to_page', ['name' => $tree->page->name]) }}</a>
             </div>
```

Create `resources/views/tree/whole.blade.php`:

```blade
@php
    use App\Support\Kinship;
    use App\Support\TreeLayout;

    $outline = 'inline-flex min-h-12 cursor-pointer items-center justify-center rounded-button border border-sage-mid bg-surface-raised px-6 text-center text-ui font-medium text-sage hover:bg-sage-tint';
    $title = __('tree.whole_title', ['of' => Kinship::possessive($tree->page->name)]);
    $wreath = $layout->count() <= 12;
@endphp
<x-layouts.app :title="$title" :noindex="true" mood="calm">
    <div class="flex flex-col items-center gap-6 px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex flex-col gap-1 text-center">
            <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ $title }}</h1>
            <p class="leading-[1.7]">@digits(__('tree.whole_count', ['generations' => $layout->generations, 'count' => $layout->count()]))</p>
        </div>
        <div class="flex flex-wrap justify-center gap-2.5">
            @if ($canAdd)
                <a href="{{ $tree->url('memorials.family.add', ['to' => $middle->slug]) }}" rel="nofollow" class="inline-flex min-h-12 items-center justify-center rounded-button bg-sage px-6 text-ui font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised">{{ __('tree.add') }}</a>
            @endif
            <a href="{{ $tree->url('memorials.family', ['person' => $middle->slug]) }}" class="{{ $outline }}">{{ __('tree.close_only') }}</a>
        </div>
        <ul class="glass flex flex-wrap justify-center gap-x-6 gap-y-2 rounded-card px-5 py-2.5 text-meta">
            @foreach (['is-page' => 'tree.state_page', 'is-leaf' => 'tree.state_name', ...($tree->isFamily() ? ['is-living' => 'tree.state_living'] : [])] as $shape => $text)
                <li class="flex items-center gap-2"><span aria-hidden="true" class="tree-badge is-key {{ $shape }}"></span>{{ __($text) }}</li>
            @endforeach
        </ul>

        {{-- Wider than the screen: it scrolls sideways in its own box, with the middle person in view (app.js). --}}
        <div class="w-full overflow-x-auto pb-4" tabindex="0" role="region" aria-label="{{ $title }}" data-tree-middle="{{ $layout->xOf($middle) }}">
            <div class="relative mx-auto" style="width: {{ $layout->width }}px; height: {{ $layout->height }}px">
                <svg width="{{ $layout->width }}" height="{{ $layout->height }}" aria-hidden="true" class="tree-line absolute inset-0" style="height: {{ $layout->height }}px">
                    @foreach ($layout->branches as $branch)
                        <path d="{{ $branch['path'] }}" />
                        @if ($branch['leaf'])
                            <path class="tree-leaves" transform="translate({{ $branch['leaf'][0] }} {{ $branch['leaf'][1] }})" d="M0 0C-5-12-15-14-22-11C-19-2-9 3 0 0ZM0 0C5-12 15-14 22-11C19-2 9 3 0 0Z" />
                        @endif
                    @endforeach
                </svg>
                @foreach ($layout->cards as $card)
                    @php($shown = $tree->shown($card['person']))
                    <div class="absolute px-2" style="left: {{ $card['x'] - TreeLayout::COLUMN / 2 }}px; top: {{ $card['y'] }}px; width: {{ TreeLayout::COLUMN }}px">
                        @if ($card['pointer'])
                            {{-- Drawn once already: this one only points there. --}}
                            <a href="#p-{{ $card['person']->slug }}" class="tree-plate mt-6 block text-meta">{{ $shown->name }}<span class="block text-label text-sage">{{ __('tree.elsewhere') }}</span></a>
                        @else
                            <div id="p-{{ $card['person']->slug }}" class="flex flex-col items-center">
                                <x-tree.person :tree="$tree" :person="$card['person']" :label="$labels[$card['person']->id]" :middle="$card['person']->is($middle)" :wreath="$wreath" class="tree-card w-full" />
                                @if ($card['family'])
                                    <a href="{{ $tree->url('memorials.family.tree', ['person' => $card['person']->slug]) }}" class="mt-1 inline-flex min-h-11 items-center text-meta text-sage underline underline-offset-4">{{ __('tree.their_family') }}</a>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <details class="glass sheet w-full max-w-190">
            <summary class="min-h-11 cursor-pointer font-medium text-ink">{{ __('tree.as_list') }}</summary>
            @include('tree.nested', ['items' => $layout->nested])
        </details>
        <a href="{{ $tree->url('memorials.show') }}" class="inline-flex min-h-11 items-center text-ui text-sage underline underline-offset-4">{{ __('tree.to_page', ['name' => $tree->page->name]) }}</a>
        <p class="text-center text-meta leading-[1.6] text-muted">{{ __('tree.not_legal') }}</p>
    </div>
</x-layouts.app>
```

- [ ] **Step 6: Also**

Run `npm run build`, then open it at 1440px and 390px. The middle person must be in view at the start, and only the tree's own box may scroll sideways.

- [ ] **Step 7: See it pass, check everything**

Run at the same time:

```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact --parallel --processes=3
vendor/bin/phpstan analyse
```

Expected: all pass, 0 errors.

- [ ] **Step 8: Commit, tick the task in `.scratch/roadmap.md`, report and stop**

```bash
git add -A
git commit -m "feat: draw the whole family tree" -m "Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>"
```

---

### Task 9: The family section on the memorial page

**Files:**
- Modify: `app/Http/Controllers/MemorialController.php`, `lang/bn/admin.php`, `lang/bn/tree.php`, `lang/en/admin.php`, `lang/en/tree.php`, `resources/views/admin/memorial-form.blade.php`, `resources/views/memorial.blade.php`
- Test: `tests/Feature/MemorialFamilySectionTest.php`

**Interfaces:**
- Consumes: `FamilyTree::open()`, `hasRelatives()`, `url()`, `growTree`.
- Produces: `$tree` in `memorial.blade.php`: null when this visitor has nothing to see or start

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/MemorialFamilySectionTest.php`:

```php
<?php

use App\Enums\LinkType;
use App\Enums\Visibility;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => config()->set('features.family_tree', true));

function pageWithSon(bool $living): Memorial
{
    $page = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
    linkUp(LinkType::ParentOf, Person::ofPage($page), relativeOn($page, ['name_bn' => 'কামাল হোসেন', 'is_living' => $living]));

    return $page;
}

it('leaves the page as it was while the switch is off', function () {
    config()->set('features.family_tree', false);
    $page = pageWithSon(living: false);

    actingAs($page->owner ?? throw new RuntimeException)->get(route('memorials.show', $page))->assertOk()->assertDontSee('family-heading', false);
});

it('leads a visitor to the tree only when there is someone they may see', function () {
    $shown = pageWithSon(living: false);
    $hidden = pageWithSon(living: true);

    get(route('memorials.show', $shown))->assertSee(route('memorials.family', $shown));
    get(route('memorials.show', $hidden))->assertDontSee('family-heading', false)->assertDontSee('কামাল');
    actingAs(memberOf($hidden))->get(route('memorials.show', $hidden))->assertSee(route('memorials.family', $hidden));
});

it('offers the family to start a tree, and never on a page with no owner', function () {
    $page = familyPage();
    actingAs($page->owner ?? throw new RuntimeException)->get(route('memorials.show', $page))->assertSee(__('tree.section_start'));

    get(route('memorials.show', Memorial::factory()->notable()->create(['notable_field' => null])))->assertDontSee('family-heading', false);
});

it('keeps the secret key in the address of a page opened by its link', function () {
    $page = pageWithSon(living: false);
    $page->update(['visibility' => Visibility::Link]);

    get(route('memorials.show', [$page, 'key' => $page->link_token]))->assertSee(route('memorials.family', [$page, 'key' => $page->link_token]));
});

it('tells an admin how many names go with a page', function () {
    $page = pageWithSon(living: true);

    actingAs(User::factory()->create(['is_admin' => true]))->get(route('admin.memorials.edit', $page))->assertOk()
        ->assertSee('আরও ১ জনের নামও')->assertDontSee('কামাল');
});
```

- [ ] **Step 2: See it fail**

Run: `php artisan test --compact --filter=MemorialFamilySectionTest`
Expected: FAIL, the page has no "পরিবার" section.

- [ ] **Step 3: Give the page its tree**

Change `app/Http/Controllers/MemorialController.php`:

```diff
@@ -10,4 +10,5 @@
 use App\Models\Memorial;
 use App\Models\Person;
+use App\Support\FamilyTree;
 use chillerlan\QRCode\Common\EccLevel;
 use chillerlan\QRCode\QRCode;
@@ -36,4 +37,5 @@ public function show(Request $request, Memorial $memorial): View
         return view('memorial', [
             'memorial' => $memorial,
+            'tree' => $this->treeLink($request, $memorial, $isFamily),
             'media' => $media,
             'portrait' => $media->first(fn (Media $item): bool => $item->kind === MediaKind::Photo && $item->audience === Audience::Everyone),
@@ -47,4 +49,15 @@ public function show(Request $request, Memorial $memorial): View
     }
 
+    /** The family tree, when there is something in it this visitor may see or start. */
+    private function treeLink(Request $request, Memorial $memorial, bool $isFamily): ?FamilyTree
+    {
+        if (! config('features.family_tree')) {
+            return null;
+        }
+        $tree = FamilyTree::open($memorial, $request->user());
+
+        return $tree->hasRelatives() || ($isFamily && $request->user()?->can('growTree', $memorial)) ? $tree : null;
+    }
+
     /**
      * A card to print, with a QR code that opens the page. A family-only page has none:
```


- [ ] **Step 4: Write the words**

Change `lang/bn/admin.php`:

```diff
@@ -172,4 +172,5 @@
         'delete' => 'স্মৃতিঘরটি মুছুন',
         'delete_confirm' => 'এই স্মৃতিঘরটি মুছে দেবেন? এটি ফেরানো যাবে না।',
+        'delete_names' => 'পাতাটি মুছলে এর পরিবারের গাছ থেকে আরও :count জনের নামও মুছে যাবে।',
         'deleted' => '“:name” মুছে ফেলা হয়েছে।',
         'view' => 'পাতাটি দেখুন',
```

Change `lang/bn/tree.php`:

```diff
@@ -81,4 +81,9 @@
     'their_family' => 'তাঁর পরিবার',
     'as_list' => 'তালিকা হিসেবে দেখুন',
+    'section' => 'পরিবার',
+    'section_text' => 'তাঁর বাবা-মা, সন্তান আর আত্মীয়দের দেখুন।',
+    'section_empty' => 'তাঁর বাবা-মা, সন্তান আর আত্মীয়দের নাম যোগ করুন।',
+    'section_open' => 'পরিবারের গাছ দেখুন',
+    'section_start' => 'পরিবারের গাছ শুরু করুন',
     'errors' => [
         'self' => 'নিজের সাথে নিজের সম্পর্ক হয় না।',
```

Change `lang/en/admin.php`:

```diff
@@ -172,4 +172,5 @@
         'delete' => 'Delete this memorial',
         'delete_confirm' => 'Delete this memorial? This cannot be undone.',
+        'delete_names' => 'Deleting the page also deletes :count more names in its family tree.',
         'deleted' => '“:name” was deleted.',
         'view' => 'View page',
```

Change `lang/en/tree.php`:

```diff
@@ -81,4 +81,9 @@
     'their_family' => 'Their family',
     'as_list' => 'See as a list',
+    'section' => 'Family',
+    'section_text' => 'See their parents, children and relatives.',
+    'section_empty' => 'Add the names of their parents, children and relatives.',
+    'section_open' => 'See the family tree',
+    'section_start' => 'Start the family tree',
     'errors' => [
         'self' => 'Nobody can be their own relative.',
```


- [ ] **Step 5: Write the section and the admin warning**

Change `resources/views/admin/memorial-form.blade.php`:

```diff
@@ -15,8 +15,12 @@
 
     @if ($memorial)
+        @php($names = $memorial->people()->where(fn ($query) => $query->whereNull('memorial_id')->orWhere('memorial_id', $memorial->id))->count())
         <form method="POST" action="{{ route('admin.memorials.destroy', $memorial) }}" onsubmit="return confirm({{ Js::from(__('admin.memorial.delete_confirm')) }})"
             class="mt-6 border-t border-line pt-6">
             @csrf
             @method('DELETE')
+            @if ($names > 1)
+                <p class="mb-3 text-meta">@digits(__('admin.memorial.delete_names', ['count' => $names - 1]))</p>
+            @endif
             <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-button border border-line px-4 text-meta text-gold hover:border-gold">{{ __('admin.memorial.delete') }}</button>
         </form>
```

Change `resources/views/memorial.blade.php`:

```diff
@@ -182,4 +182,17 @@ class="inline-flex min-h-13 items-center justify-center self-stretch rounded-but
                     @endif
 
+                    @if ($tree)
+                        <section aria-labelledby="family-heading" class="flex flex-col items-start gap-3.5">
+                            <h2 id="family-heading" class="text-2xl md:text-3xl">{{ __('tree.section') }}</h2>
+                            <p class="max-w-[60ch] leading-[1.7]">{{ __($tree->hasRelatives() ? 'tree.section_text' : 'tree.section_empty') }}</p>
+                            @php($button = 'min-h-12 items-center justify-center rounded-[14px] border border-sage-mid px-6 text-ui font-medium text-sage hover:bg-sage-tint')
+                            {{-- Close family on a phone; the whole tree where there is room for it. --}}
+                            <a href="{{ $tree->url('memorials.family') }}" class="{{ $button }} {{ $tree->hasRelatives() ? 'inline-flex lg:hidden' : 'inline-flex' }}">{{ __($tree->hasRelatives() ? 'tree.section_open' : 'tree.section_start') }}</a>
+                            @if ($tree->hasRelatives())
+                                <a href="{{ $tree->url('memorials.family.tree') }}" class="{{ $button }} hidden lg:inline-flex">{{ __('tree.section_open') }}</a>
+                            @endif
+                        </section>
+                    @endif
+
                     @if ($circle['links'])
                         <section aria-labelledby="relations-heading" class="flex flex-col gap-3.5">
```

- [ ] **Step 6: Also**

Also run: `php artisan test --compact --filter='MemorialPageTest|AdminMemorialTest'`.

- [ ] **Step 7: See it pass, check everything**

Run at the same time:

```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact --parallel --processes=3
vendor/bin/phpstan analyse
```

Expected: all pass, 0 errors.

- [ ] **Step 8: Commit, tick the task in `.scratch/roadmap.md`, report and stop**

```bash
git add -A
git commit -m "feat: family section on the memorial page" -m "Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>"
```

---

### Task 10: Privacy page and the last look

**Files:**
- Modify: `lang/bn/privacy.php`, `lang/en/privacy.php`
- Test: `tests/Feature/PrivacyPageTest.php`

**Interfaces:**
- Consumes: everything above.
- Produces: nothing new for code.

- [ ] **Step 1: Write the failing test**

Change `tests/Feature/PrivacyPageTest.php`:

```diff
@@ -21,2 +21,13 @@
         ->assertSeeText('Who sees what');
 });
+
+it('says what a family tree keeps, who sees the living, and how to take a name out', function (string $locale, array $lines) {
+    $page = withSession(['locale' => $locale])->get(route('privacy'))->assertOk();
+
+    foreach ($lines as $line) {
+        $page->assertSeeText($line);
+    }
+})->with([
+    'Bangla' => ['bn', ['পরিবারের গাছে:', 'জীবিত মানুষের নাম দেখে শুধু সেই পাতার পরিবার', 'আপনি নিজে তা সরাতে পারেন']],
+    'English' => ['en', ['In a family tree:', 'a living person is seen only by the family of the page they were added from', 'you can take it out yourself']],
+]);
```

- [ ] **Step 2: See it fail**

Run: `php artisan test --compact --filter=PrivacyPageTest`
Expected: FAIL, the new lines are missing.

- [ ] **Step 3: Write the lines**

Change `lang/bn/privacy.php`:

```diff
@@ -16,4 +16,5 @@
                 '**পরিবারে যোগ দিলে:** আপনার দেওয়া নাম আর সম্পর্ক। যোগ দেওয়ার অনুরোধের সময় পরিবার আপনার ফোনের শেষ তিনটি সংখ্যাও দেখে।',
                 '**পাতার দায়িত্ব বদলালে:** কে কাকে, কবে, কেন দিলেন, তার হিসাব। কাউকে দিতে তাঁর মোবাইল নম্বর লিখলে, তিনি উত্তর দিলে বা ৩০ দিন পেরোলে নম্বরটি মুছে যায়।',
+                '**পরিবারের গাছে:** আত্মীয়ের নাম, সম্পর্ক, জীবিত না প্রয়াত, আর জানা থাকলে নারী বা পুরুষ ও জন্ম-মৃত্যুর সাল। ফোন নম্বর বা ঠিকানা চাই না।',
             ],
         ],
@@ -30,4 +31,5 @@
                 'পাতাটি কে দেখবে, পরিবার ঠিক করে: সবাই, শুধু পরিবার, অথবা যার কাছে গোপন লিংক আছে। নতুন পাতা শুরুতে “শুধু পরিবার” থাকে।',
                 'পরিবারের যাঁরা যোগ দিয়েছেন, তাঁরা একে অন্যের নাম, সম্পর্ক আর কে কোন ছবি দিয়েছেন দেখেন। বাইরের মানুষ দেখেন শুধু যা পাতার দায়িত্বে থাকা মানুষটি সবার জন্য খুলে দিয়েছেন। স্মৃতির নিচে আপনার নাম থাকে শুধু আপনি টিক দিলে।',
+                'পরিবারের গাছে জীবিত মানুষের নাম দেখে শুধু সেই পাতার পরিবার, যেখান থেকে নামটি যোগ হয়েছে। প্রয়াত আত্মীয়ের নাম দেখেন যাঁরা পাতাটি খুলতে পারেন।',
                 'খোঁজে, “আজ স্মরণে” অংশে আর সার্চ ইঞ্জিনে আসে শুধু সবার জন্য খোলা পাতা।',
                 'জীবিত হোক বা প্রয়াত, কারও নাম বা ছবি সম্মতি ছাড়া সবার সামনে আসে না: প্রয়াত মানুষের বেলায় পরিবারের সম্মতি, জীবিত মানুষের বেলায় তাঁর নিজের।',
@@ -50,4 +52,5 @@
                 'পাতার মালিক যেকোনো সময় পাতাটি সম্পাদনা করতে পারেন।',
                 'পরিবার থেকে যেকোনো সময় বেরিয়ে যেতে পারেন; আপনার দেওয়া ছবি ও স্মৃতি রেখে যাবেন না সরিয়ে নেবেন, তা আপনি ঠিক করবেন।',
+                'পরিবারের গাছে আপনার নাম থাকলে আপনি নিজে তা সরাতে পারেন। অ্যাকাউন্ট না থাকলে আমাদের জানান, আমরা সরিয়ে দেব।',
                 'পাতা বা অ্যাকাউন্ট মুছতে চাইলে আমাদের জানান।',
                 'আপনার বা আপনার পরিবারের কারও পাতা আপনার সম্মতি ছাড়া কেউ তৈরি করলে আমাদের জানান। আমরা দ্রুত পাতাটি সবার কাছ থেকে সরিয়ে দেব।',
```

Change `lang/en/privacy.php`:

```diff
@@ -16,4 +16,5 @@
                 '**When you join a family page:** the name and relation you give. While you are asking to join, the family also sees the last three digits of your phone.',
                 '**When a page changes hands:** who gave it to whom, when and why. If you type someone\'s phone number to offer them a page, it is deleted once they answer or after 30 days.',
+                '**In a family tree:** a relative\'s name, how they are related, whether they are living, and, if known, whether they are a man or a woman and the years of birth and death. We do not ask for their phone number or address.',
             ],
         ],
@@ -30,4 +31,5 @@
                 'The family decides who can see the page: everyone, family only, or anyone with the secret link. A new page starts as family only.',
                 'Family members who have joined see each other\'s names and relations, and who added each photo. Others see only what the person who looks after the page has opened to everyone. Your name is shown under your memory only if you tick it.',
+                'In a family tree, a living person is seen only by the family of the page they were added from. A relative who has passed away is seen by anyone who may open that page.',
                 'Search, “Remembered today” and search engines show only pages open to everyone.',
                 'Living or passed away, no one\'s name or photo is shown to the public without consent: the family\'s for someone who has died, the person\'s own for someone living.',
@@ -50,4 +52,5 @@
                 'A page\'s owner can edit it at any time.',
                 'You can leave a family page at any time, and choose whether your photos and memory stay or go.',
+                'If your name is in a family tree, you can take it out yourself. If you have no account, let us know and we will take it out.',
                 'To delete a page or an account, let us know.',
                 'If someone made a page for you or a family member without your consent, let us know. We will quickly take the page away from public view.',
```

- [ ] **Step 4: Date, decisions, and a look at all four themes**

Set the date in `resources/views/privacy.blade.php` and in `PrivacyPageTest` to the day this is committed.

Add to "Decided (2026-12-23, family tree)" in `docs/decisions.md`:

```markdown
- The tree is built, switched off (`FEATURE_FAMILY_TREE`). It goes on for the
  live site only when the owner says so. Merging two families' trees comes
  next.
```

Set the spec's status line to "built, switched off".

With the switch on locally and invented people, open close family, first time, add, one person, whole tree and the memorial page in dawn, day, dusk and night, at 390px and 1440px. Check: text contrast at least 4.5:1, no sideways scroll of the page, focus outline visible on every person. Remove the invented people afterwards.

If an admin is asked to take a name out for someone without an account, it is done on the server with `RemovePerson`; there is no admin screen for it.

- [ ] **Step 5: See it pass, check everything**

Run at the same time:

```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact --parallel --processes=3
vendor/bin/phpstan analyse
```

Expected: all pass, 0 errors.

- [ ] **Step 6: Commit, tick the task in `.scratch/roadmap.md`, report and stop**

```bash
git add -A
git commit -m "feat: say on the privacy page what a family tree keeps" -m "Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>"
```

---

## After the last task

- Ask the owner before merging or pushing, and ask again before the switch goes on. To switch on: `FEATURE_FAMILY_TREE=true` in the live `.env`, then `php artisan config:cache` as the site's user.
- Next spec: finding and merging repeats (two families, one grandfather). Then "are we related?".
