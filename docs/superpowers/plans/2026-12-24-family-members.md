# Family Members, Shared Photos and Handing Over Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Relatives join a memorial page, add photos and stories the owner approves for the public, and the page can pass to another person.

**Architecture:** `memorial_members` says who is family, and `Memorial::isFamily()` is the one question every rule asks. `audience` on media and stories says who may see each item, and `Media::visibleTo()` is the one filter. `TransferMemorial` is the one action that changes an owner. Screens are Livewire components, or plain form posts where one tap is enough.

**Tech Stack:** Laravel 13, Livewire 4, Blade, Tailwind, PostgreSQL 16, Pest, Larastan level 6. No new dependency.

**Spec:** `docs/superpowers/specs/2026-12-23-family-members-design.md`. **Pictures:** `design/family-members/01-…10-*.webp`.

## Global Constraints

- No new Composer or npm package. Never edit a migration that has run. Never run `migrate:fresh` or `db:wipe`.
- All text in `lang/bn` and `lang/en`; none in Blade. Bengali numerals through `@digits(...)`.
- A living person is never named to the public without their consent. A page someone may not open answers 404, never 403.
- Every rule is enforced on the server and tested there, not only hidden on the screen.
- No SMS. WhatsApp links are opened by the user; we send nothing.
- Pages use `<x-layouts.app :noindex="true" mood="still">`. Touch targets at least 44px (`min-h-11`).
- Constants: invite 14 days, offer 30 days, 5 requests waiting per account, 30 days before asking again, story 5,000 characters.
- Before every commit: `vendor/bin/pint --dirty --format agent`, the task's tests, `vendor/bin/phpstan analyse`. Before "done" on a task: the whole suite.
- After any Blade change that adds new Tailwind classes: `npm run build`.
- Commit messages end with `Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>`.
- Do not push or merge: a push to `main` deploys the live site.

## Settled while planning (the spec now says the same)

1. **Order.** Members come before handing over, because the old owner stays as a member.
2. **`/m/{memorial}/members`**, not `/family`: the tree spec has reserved `/family`.
3. **One pending transfer per page *and kind*.** With one per page, a member's request to an admin would stop the owner handing over.
4. **A story keeps its writer's name and relation** (`author_name`, `author_relation`), so it still has them after the writer leaves. Deleting the account clears both.
5. **`memorial_transfers.cause`** holds died / unreachable / other, so it can be shown in both languages. A fourth kind, `death`, records approved death reports.
6. **A page with no owner** keeps its members, who can open it and ask an admin for it. Nobody can join or add to it until it has an owner.
7. **A member who changes the caption** of an approved photo sends it back for approval, as with a story.
8. **The person a page is about** never becomes a member when their death report is approved.
9. **Left out: putting photos in order.** The first spec said the owner orders photos, but no such screen exists today. It is a separate task.

## File map

| File | Job |
|---|---|
| `app/Enums/{MemberStatus,TransferKind,TransferStatus,TransferCause,Audience}.php` | The fixed values |
| `app/Models/{MemorialMember,MemorialInvite,MemorialTransfer,MemorialStory}.php` | One per new table |
| `app/Actions/TransferMemorial.php` | The only place an owner changes |
| `app/Actions/AcceptPageOffer.php` | The chosen person says yes |
| `app/Actions/JoinFamily.php`, `LeaveFamily.php` | Joining and leaving, with their limits |
| `app/Livewire/{HandOver,FamilyManager,ApproveContributions,StoryEditor}.php` | Owner and family screens |
| `app/Livewire/Admin/TransferQueue.php` | Members asking an admin for a page |
| `app/Http/Controllers/{JoinController,PageOfferController,PageRequestController}.php` | Plain form posts |
| `app/Support/FamilyInbox.php` | What is waiting for an owner, and the one email |
| `resources/views/family/*.blade.php` | The pages |
| `lang/{bn,en}/family.php` | All the words |

---

### Task 1: Who is family

**Files:**
- Create: `app/Enums/MemberStatus.php`, `app/Models/MemorialMember.php`, `database/factories/MemorialMemberFactory.php`, a migration, `lang/bn/family.php`, `lang/en/family.php`
- Modify: `app/Models/Memorial.php`, `app/Policies/MemorialPolicy.php`, `app/Http/Controllers/MyMemorialsController.php`, `resources/views/my-memorials.blade.php`, `tests/Pest.php`
- Test: `tests/Feature/FamilyAccessTest.php`

**Interfaces:**
- Produces: `Memorial::members(): HasMany`, `Memorial::hasActiveMember(User $user): bool`, `Memorial::isFamily(?User $user): bool`, `Memorial::takesMembers(): bool`; `MemorialMember::scopeActive()`, `scopePending()`, `label(): string`; test helpers `familyPage(array $attributes = []): Memorial` and `memberOf(Memorial $memorial, array $attributes = []): User`.

- [ ] **Step 1: Make the files**

```bash
php artisan make:migration create_memorial_members_table --no-interaction
php artisan make:test --pest FamilyAccessTest --no-interaction
```

- [ ] **Step 2: Add the shared test helpers** at the end of `tests/Pest.php`

```php
/**
 * A family-only page with an owner.
 *
 * @param  array<string, mixed>  $attributes
 */
function familyPage(array $attributes = []): Memorial
{
    return Memorial::factory()->familyOnly()->create($attributes + ['owner_id' => User::factory()->create()->id]);
}

/**
 * Someone who has joined the page's family.
 *
 * @param  array<string, mixed>  $attributes
 */
function memberOf(Memorial $memorial, array $attributes = []): User
{
    $user = User::factory()->create();
    MemorialMember::factory()->for($memorial)->for($user)->create($attributes);

    return $user;
}
```

with `use App\Models\Memorial; use App\Models\MemorialMember; use App\Models\User;` at the top.

- [ ] **Step 3: Write the failing test** `tests/Feature/FamilyAccessTest.php`

```php
<?php

use App\Enums\MemberStatus;
use App\Models\Memorial;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('lets a member open a family-only page, and a link-only page without its key', function () {
    $family = familyPage();
    actingAs(memberOf($family));
    get(route('memorials.show', $family))->assertOk();

    $link = familyPage(['visibility' => 'link']);
    actingAs(memberOf($link));
    get(route('memorials.show', $link))->assertOk();
});

it('keeps out someone waiting or declined', function (MemberStatus $status) {
    $page = familyPage();
    actingAs(memberOf($page, ['status' => $status]));

    get(route('memorials.show', $page))->assertNotFound();
})->with([MemberStatus::Pending, MemberStatus::Declined]);

it('gives a member of one page nothing on another', function () {
    actingAs(memberOf(familyPage()));

    get(route('memorials.show', familyPage()))->assertNotFound();
});

it('does not let a member edit the page', function () {
    $page = familyPage();
    actingAs(memberOf($page));

    get(route('memorials.edit', $page))->assertNotFound();
});

it('gives an admin no way into a family-only page', function () {
    actingAs(User::factory()->create(['is_admin' => true]));

    get(route('memorials.show', familyPage()))->assertNotFound();
});

it('ignores members on an own page while alive', function () {
    $subject = User::factory()->create();
    $own = Memorial::factory()->living()->familyOnly()->create(['owner_id' => $subject->id, 'subject_user_id' => $subject->id]);
    actingAs(memberOf($own));

    get(route('memorials.show', $own))->assertNotFound();
    expect($own->takesMembers())->toBeFalse();
});

it('takes no members on a বরেণ্য page or a page without an owner', function () {
    expect(Memorial::factory()->notable()->create()->takesMembers())->toBeFalse()
        ->and(Memorial::factory()->create()->takesMembers())->toBeFalse()
        ->and(familyPage()->takesMembers())->toBeTrue();
});

it('keeps the page open to its members when the owner\'s account is gone', function () {
    $page = familyPage();
    $member = memberOf($page);
    $page->owner?->delete();

    actingAs($member);
    get(route('memorials.show', $page))->assertOk();
});

it('lists the pages someone has joined under my pages', function () {
    $page = familyPage(['name_bn' => 'আব্দুল মালেক']);
    familyPage(['name_bn' => 'অন্য পরিবার']);
    actingAs(memberOf($page));

    get(route('my.memorials'))->assertOk()->assertSee('আব্দুল মালেক')->assertDontSee('অন্য পরিবার')
        ->assertDontSee(route('memorials.edit', $page));
});
```

- [ ] **Step 4: Run it**

Run: `php artisan test --compact tests/Feature/FamilyAccessTest.php`
Expected: FAIL, `Class "App\Enums\MemberStatus" not found`

- [ ] **Step 5: Write the enum, migration, model and factory**

`app/Enums/MemberStatus.php`

```php
<?php

namespace App\Enums;

/** Where someone stands with a page's family. Declined also covers a member the owner removed. */
enum MemberStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Declined = 'declined';
}
```

Migration:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Relatives who have joined a page, or asked to. The page's owner has no row here. */
    public function up(): void
    {
        Schema::create('memorial_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memorial_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80)->nullable();
            $table->string('relation', 40)->nullable();
            $table->string('status', 10);
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['memorial_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memorial_members');
    }
};
```

`app/Models/MemorialMember.php`

```php
<?php

namespace App\Models;

use App\Enums\MemberStatus;
use Database\Factories\MemorialMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A relative who has joined a page's family, or asked to. Only an active one sees anything.
 *
 * @property int $id
 * @property int $memorial_id
 * @property int $user_id
 * @property string|null $name
 * @property string|null $relation
 * @property MemberStatus $status
 * @property int|null $invited_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 */
#[Unguarded]
class MemorialMember extends Model
{
    /** @use HasFactory<MemorialMemberFactory> */
    use HasFactory;

    /** Requests to join that one account may have waiting, over all pages. */
    public const MAX_WAITING = 5;

    /** Days before a declined person may ask the same page again. */
    public const ASK_AGAIN_DAYS = 30;

    /**
     * @param  Builder<MemorialMember>  $query
     * @return Builder<MemorialMember>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', MemberStatus::Active);
    }

    /**
     * @param  Builder<MemorialMember>  $query
     * @return Builder<MemorialMember>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', MemberStatus::Pending);
    }

    /** Their name for the family; never empty. */
    public function label(): string
    {
        return filled($this->name) ? (string) $this->name : (string) __('family.someone');
    }

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => MemberStatus::class, 'decided_at' => 'datetime'];
    }
}
```

`database/factories/MemorialMemberFactory.php`

```php
<?php

namespace Database\Factories;

use App\Enums\MemberStatus;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A relative who has joined; pending() is one still waiting for a yes.
 *
 * @extends Factory<MemorialMember>
 */
class MemorialMemberFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'memorial_id' => Memorial::factory()->familyOnly(),
            'user_id' => User::factory(),
            'name' => 'ইমরান চৌধুরী',
            'relation' => 'নাতি',
            'status' => MemberStatus::Active,
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => MemberStatus::Pending]);
    }
}
```

- [ ] **Step 6: Add the questions to `app/Models/Memorial.php`**, after `heirs()`

```php
    /**
     * Relatives who joined or asked to, oldest first. The owner is not among them.
     *
     * @return HasMany<MemorialMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(MemorialMember::class)->orderBy('id');
    }

    /** Has this person joined, on a page that can have members? */
    public function hasActiveMember(User $user): bool
    {
        return ! $this->isOwnPageWhileAlive() && $this->notable_field === null
            && $this->members()->active()->where('user_id', $user->id)->exists();
    }

    /** The page's family: its owner and the relatives who joined. */
    public function isFamily(?User $user): bool
    {
        return $user !== null && ($this->owner_id === $user->id || $this->hasActiveMember($user));
    }

    /** May relatives join and add to it? Not an own page while alive, a বরেণ্য page or one with no owner. */
    public function takesMembers(): bool
    {
        return $this->owner_id !== null && $this->notable_field === null && ! $this->isOwnPageWhileAlive();
    }
```

- [ ] **Step 7: Open the page to them.** In `MemorialPolicy::view`, replace `if ($this->owns($user, $memorial)) {` with `if ($memorial->isFamily($user)) {`. In the class comment replace the `family:` line with ` * - family: the owner and the relatives who have joined (memorial_members, active).`

- [ ] **Step 8: List joined pages.** In `MyMemorialsController`, add to the view data:

```php
            'joined' => MemorialMember::query()->active()->whereBelongsTo($user)
                ->whereHas('memorial', fn ($query) => $query->whereNull('notable_field'))
                ->with('memorial')->latest('id')->get(),
```

with `use App\Models\MemorialMember;`. In `resources/views/my-memorials.blade.php`, after the `@endif` that closes `@if ($memorials->isEmpty())`:

```blade
            @if ($joined->isNotEmpty())
                <section class="glass sheet flex flex-col gap-2" aria-labelledby="joined-heading">
                    <h2 id="joined-heading" class="font-serif text-xl font-medium text-ink">{{ __('family.joined_heading') }}</h2>
                    <ul class="flex flex-col divide-y divide-line">
                        @foreach ($joined as $member)
                            <li class="flex items-center justify-between gap-4 py-3">
                                <span class="flex min-w-0 flex-col">
                                    <span class="font-serif text-lg font-medium text-ink">{{ $member->memorial->name }}</span>
                                    @if ($member->relation)
                                        <span class="text-meta text-muted">{{ __('family.you_are', ['relation' => $member->relation]) }}</span>
                                    @endif
                                </span>
                                <a href="{{ route('memorials.show', $member->memorial) }}" class="inline-flex min-h-11 shrink-0 items-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('editor.view') }}</a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
```

- [ ] **Step 9: Write all the words now**, so later tasks only use them. `lang/bn/family.php`:

```php
<?php

return [
    'someone' => 'পরিবারের একজন',
    'joined_heading' => 'পরিবারের পাতা',
    'you_are' => 'সম্পর্ক: :relation',
    'back' => 'ফিরে যান',

    // The list of members
    'title' => 'এই পাতার পরিবার',
    'waiting_heading' => 'যোগ দিতে চান',
    'invited_by' => ':name তাঁকে ডেকেছেন। ইনিই কি তিনি?',
    'asked' => 'তিনি নিজে অনুরোধ করেছেন। ইনি কি আপনাদের পরিবারের?',
    'phone_ends' => 'ফোনের শেষে :digits',
    'yes_them' => 'হ্যাঁ, ইনিই',
    'no' => 'না',
    'members_heading' => 'পরিবারে আছেন',
    'you' => 'আপনি',
    'looks_after' => 'পাতার দায়িত্বে',
    'remove' => 'সরান',
    'remove_confirm' => 'তাঁকে সরাবেন? তিনি আর পাতাটি পরিবারের একজন হিসেবে দেখতে পারবেন না। তাঁর ছবি ও স্মৃতি থেকে যাবে।',
    'invite' => 'পরিবারের কাউকে ডাকুন',
    'invite_message' => ':name-এর স্মৃতির পাতায় আপনাকে ডাকছি। আপনার কাছে তাঁর যে ছবি বা স্মৃতি আছে, এখানে যোগ করতে পারবেন।',
    'invite_preview' => 'বার্তাটি এমন হবে',
    'invite_send' => 'WhatsApp-এ পাঠান',
    'invite_copy' => 'লিংক কপি করুন',
    'invite_copied' => 'কপি হয়েছে',
    'invite_facts' => [
        'লিংকটি একজনই ব্যবহার করতে পারবেন।',
        '১৪ দিন পর লিংকটি আর কাজ করবে না।',
        'তিনি যোগ দিতে চাইলে আপনাকে দেখে হ্যাঁ বলতে হবে। তার আগে তিনি পাতার কিছু দেখতে পাবেন না।',
    ],
    'invite_too_many' => 'অল্প সময়ে অনেকগুলো লিংক তৈরি হয়েছে। এক ঘণ্টা পরে আবার চেষ্টা করুন।',
    'leave' => 'পরিবার থেকে বেরিয়ে যান',
    'leave_question' => 'আপনার দেওয়া ছবি ও স্মৃতি কী হবে?',
    'leave_keep' => 'থেকে যাক, আমি বেরিয়ে যাই',
    'leave_take' => 'সেগুলোও মুছে দিন',
    'left' => 'আপনি পরিবার থেকে বেরিয়ে গেছেন।',

    // Joining
    'join_title' => 'পরিবারে যোগ দিন',
    'join_invited' => ':name আপনাকে ডেকেছেন',
    'join_page' => ':name-এর স্মৃতির পাতায়',
    'join_ask' => 'আমি এই পরিবারের একজন',
    'join_sign_in' => 'লগ ইন করে যোগ দিন',
    'join_name' => 'আপনার নাম',
    'join_relation' => 'আপনি :name-এর কে হন?',
    'relations' => ['ছেলে', 'মেয়ে', 'স্ত্রী', 'স্বামী', 'নাতি', 'নাতনি', 'ভাই', 'বোন', 'ভাতিজা'],
    'relation_other' => 'অন্য কিছু হলে লিখুন',
    'join_privacy' => 'আপনার নাম, সম্পর্ক আর ফোনের শেষ তিনটি সংখ্যা এই পরিবার দেখবে। বাইরের কেউ দেখবে না।',
    'join_send' => 'যোগ দিতে চাই',
    'join_name_required' => 'আপনার নাম লিখুন।',
    'join_relation_required' => 'আপনি কে হন, বেছে নিন বা লিখুন।',
    'join_long' => 'লেখাটি একটু ছোট করুন।',
    'join_too_many' => 'আপনার ৫টি অনুরোধ আগে থেকেই অপেক্ষায় আছে। কোনো একটির উত্তর এলে আবার চেষ্টা করুন।',
    'join_too_soon' => 'এই পাতায় এখন আবার অনুরোধ পাঠানো যাবে না। কিছুদিন পরে চেষ্টা করুন।',
    'join_closed_title' => 'লিংকটি আর কাজ করছে না',
    'join_closed' => 'লিংকটি আগে ব্যবহার হয়েছে, বা ১৪ দিন পেরিয়ে গেছে। যিনি পাঠিয়েছেন, তাঁকে নতুন লিংক দিতে বলুন।',
    'wait_title' => 'একটু অপেক্ষা করুন',
    'wait_invited' => ':name হ্যাঁ বললেই পাতাটি খুলবে।',
    'wait_asked' => 'পাতার দায়িত্বে যিনি আছেন, তিনি হ্যাঁ বললেই আপনি যোগ দেবেন।',
    'wait_no_sms' => 'আমরা কাউকে এসএমএস পাঠাই না। তাড়া থাকলে তাঁকে নিজেই জানিয়ে দিন।',
    'wait_tell' => 'WhatsApp-এ জানান',
    'wait_message' => 'আমি OtitBD-তে :name-এর পাতায় যোগ দিতে চেয়েছি। “আমার পাতা” খুলে একটু দেখবেন।',

    // Photos and stories
    'members_link' => 'পরিবার',
    'add_link' => 'ছবি বা স্মৃতি যোগ করুন',
    'add_title' => 'ছবি ও স্মৃতি যোগ করুন',
    'add_wait_note' => 'আপনি যা যোগ করবেন, পরিবার সাথে সাথে দেখবে। পাতার দায়িত্বে যিনি আছেন, তিনি অনুমতি দিলে বাইরের মানুষও দেখবেন।',
    'given_by' => ':name দিয়েছেন',
    'given_by_you' => 'আপনি দিয়েছেন',
    'family_only' => 'শুধু পরিবার',
    'stories_heading' => 'পরিবারের স্মৃতি',
    'story_heading' => 'আপনার স্মৃতি',
    'story_label' => 'যা মনে পড়ে, লিখুন',
    'story_show_name' => 'লেখার নিচে সবাইকে আমার নাম ও সম্পর্ক দেখান',
    'story_show_name_hint' => 'টিক না দিলে বাইরের মানুষ দেখবেন “পরিবারের একজন”।',
    'story_save' => 'স্মৃতিটি রাখুন',
    'story_saved' => 'স্মৃতিটি রাখা হয়েছে।',
    'story_waits' => 'স্মৃতিটি রাখা হয়েছে। এখন শুধু পরিবার দেখছে।',
    'story_remove' => 'স্মৃতিটি মুছুন',
    'story_remove_confirm' => 'স্মৃতিটি মুছে ফেলবেন? আর ফেরত আনা যাবে না।',
    'story_required' => 'কিছু কথা লিখুন।',
    'story_long' => 'লেখাটি ৫০০০ অক্ষরের মধ্যে রাখুন।',

    // The owner decides
    'approve_title' => 'দেখে অনুমতি দিন',
    'approve_none' => 'এখন কিছু অপেক্ষায় নেই।',
    'approve_consent' => 'ছবিতে জীবিত কেউ থাকলে তাঁর সম্মতি নিয়ে নিন।',
    'approve_everyone' => 'সবাই দেখুক',
    'approve_family' => 'শুধু পরিবার',
    'approve_remove' => 'মুছে দিন',
    'approve_remove_confirm' => 'এটি মুছে দেবেন? আর ফেরত আনা যাবে না।',
    'approve_all' => 'সব কটি সবাইকে দেখান',
    'approve_named' => 'সবাই লেখার নিচে তাঁর নাম দেখবেন।',
    'approve_unnamed' => 'লেখার নিচে নাম থাকবে “পরিবারের একজন”।',
    'approve_stories' => 'সব স্মৃতি',
    'now_everyone' => 'পাতা খুললেই দেখা যায়',

    // Handing over
    'hand_title' => 'পাতাটি অন্য কাউকে দিন',
    'hand_who' => 'পাতাটি কাকে দেবেন?',
    'hand_other' => 'অন্য কেউ',
    'hand_phone' => 'তাঁর মোবাইল নম্বর',
    'hand_next' => 'এগিয়ে যান',
    'hand_choose' => 'কাকে দেবেন, বেছে নিন।',
    'hand_phone_own' => 'এটি আপনার নিজের নম্বর।',
    'hand_confirm' => ':name-কে দেবেন?',
    'hand_changes' => 'যা বদলাবে',
    'hand_changes_list' => [
        'পাতার দায়িত্ব তাঁর হবে। কী লেখা থাকবে আর কে দেখবে, তিনি ঠিক করবেন।',
        'আপনি পরিবারের একজন হয়ে থাকবেন। ছবি ও স্মৃতি যোগ করতে পারবেন।',
    ],
    'hand_stays' => 'যা একই থাকবে',
    'hand_stays_list' => ['সব ছবি, স্মৃতি ও পরিবারের মানুষ', 'পাতাটি রাখার জন্য জমা টাকা'],
    'hand_until' => 'তিনি রাজি না হওয়া পর্যন্ত পাতাটি আপনারই থাকবে। তার আগে মত বদলালে ফিরিয়ে নিতে পারবেন।',
    'hand_send' => ':name-কে দিন',
    'hand_waiting' => ':name-এর উত্তরের অপেক্ষা',
    'hand_still_yours' => 'তিনি রাজি হওয়া পর্যন্ত পাতাটি আপনারই আছে।',
    'hand_tell' => 'আমরা এসএমএস পাঠাই না, তাই তাঁকে জানিয়ে দিন। OtitBD-তে ঢুকে “আমার পাতা” খুললেই তিনি আপনার অনুরোধ দেখবেন।',
    'hand_message' => 'OtitBD-তে :name-এর স্মৃতির পাতার দায়িত্ব আপনাকে দিতে চাই। এই মোবাইল নম্বর দিয়ে লগ ইন করে “আমার পাতা” খুলুন: :url',
    'hand_expires' => '৩০ দিনের মধ্যে উত্তর না এলে অনুরোধটি নিজে থেকেই বাতিল হবে।',
    'hand_cancel' => 'ফিরিয়ে নিন',
    'offer' => ':from এই পাতার দায়িত্ব আপনাকে দিতে চান। আপনি রাজি হলে তিনি পরিবারের একজন হয়ে থাকবেন।',
    'offer_accept' => 'হ্যাঁ, দায়িত্ব নেব',
    'offer_decline' => 'না, থাক',
    'offer_days' => '৩০ দিনের মধ্যে জানালে চলবে।',
    'offer_accepted' => 'এখন থেকে :name-এর পাতাটির দায়িত্ব আপনার।',
    'offer_declined' => 'ঠিক আছে, পাতাটি আগের মতোই থাকবে।',
    'offer_gone' => 'অনুরোধটি আর নেই।',

    // Asking an admin for the page
    'ask_title' => 'পাতাটির দায়িত্ব চান',
    'ask_intro' => 'পাতার দায়িত্বে যিনি আছেন, তিনি মারা গেলে বা তাঁকে পাওয়া না গেলে আমাদের জানান। আমরা তাঁকে জানাব, তারপর যাচাই করে ঠিক করব।',
    'ask_cause' => 'কেন চান?',
    'causes' => ['died' => 'তিনি মারা গেছেন', 'unreachable' => 'তাঁকে পাওয়া যাচ্ছে না', 'other' => 'অন্য কারণ'],
    'ask_reason' => 'একটু খুলে লিখুন',
    'ask_reason_required' => 'কারণটি একটু লিখুন।',
    'ask_send' => 'অনুরোধ পাঠান',
    'ask_sent' => 'অনুরোধ পেয়েছি। আমাদের একজন যাচাই করছেন।',
    'ask_waiting' => 'এই পাতার একটি অনুরোধ আগে থেকেই যাচাইয়ের অপেক্ষায় আছে।',
    'ask_owner' => ':name এই পাতার দায়িত্ব চেয়েছেন: :cause।',
    'ask_agree' => 'রাজি আছি',
    'ask_object' => 'রাজি নই',
    'ask_answered' => 'আপনার উত্তর পেয়েছি।',

    // Telling people
    'waiting_people' => '{1} :count জন যোগ দিতে চান|[2,*] :count জন যোগ দিতে চান',
    'waiting_items' => '{1} :count টি ছবি বা স্মৃতি দেখার অপেক্ষায়|[2,*] :count টি ছবি বা স্মৃতি দেখার অপেক্ষায়',
    'moved' => 'আমাদের একজন :name-এর পাতার দায়িত্ব অন্য একজনকে দিয়েছেন। আপনি পরিবারের একজন হয়ে আছেন।',
    'mail_waiting_subject' => 'আপনার পাতায় কিছু দেখার আছে',
    'mail_waiting_line' => 'আপনার দেখাশোনার একটি পাতায় পরিবারের কিছু আপনার উত্তরের অপেক্ষায় আছে।',
    'mail_waiting_button' => 'আমার পাতা খুলুন',
    'mail_waiting_once' => 'এগুলো শেষ না হওয়া পর্যন্ত আর ইমেইল পাঠানো হবে না।',
    'mail_moved_subject' => 'একটি পাতার দায়িত্ব বদলেছে',
    'mail_moved_line' => 'আমাদের একজন আপনার দেখাশোনার একটি পাতার দায়িত্ব অন্য একজনকে দিয়েছেন। আপনি পরিবারের একজন হয়ে থাকবেন।',
];
```

`lang/en/family.php`:

```php
<?php

return [
    'someone' => 'A family member',
    'joined_heading' => 'Family pages',
    'you_are' => 'Relation: :relation',
    'back' => 'Go back',

    'title' => 'This page\'s family',
    'waiting_heading' => 'Would like to join',
    'invited_by' => ':name invited them. Is this the right person?',
    'asked' => 'They asked by themselves. Are they in your family?',
    'phone_ends' => 'phone ends in :digits',
    'yes_them' => 'Yes, it is them',
    'no' => 'No',
    'members_heading' => 'In the family',
    'you' => 'You',
    'looks_after' => 'Looks after the page',
    'remove' => 'Remove',
    'remove_confirm' => 'Remove them? They can no longer see the page as family. Their photos and story stay.',
    'invite' => 'Invite someone in the family',
    'invite_message' => 'I am inviting you to the memorial page of :name. You can add the photos and memories you have.',
    'invite_preview' => 'The message will say',
    'invite_send' => 'Send on WhatsApp',
    'invite_copy' => 'Copy the link',
    'invite_copied' => 'Copied',
    'invite_facts' => [
        'Only one person can use the link.',
        'The link stops working after 14 days.',
        'When they ask to join, you check and say yes. Until then they see nothing on the page.',
    ],
    'invite_too_many' => 'Many links were made in a short time. Try again in an hour.',
    'leave' => 'Leave the family',
    'leave_question' => 'What should happen to your photos and story?',
    'leave_keep' => 'Keep them, I will leave',
    'leave_take' => 'Delete them too',
    'left' => 'You have left the family.',

    'join_title' => 'Join the family',
    'join_invited' => ':name invited you',
    'join_page' => 'To the memorial page of :name',
    'join_ask' => 'I am in this family',
    'join_sign_in' => 'Log in to join',
    'join_name' => 'Your name',
    'join_relation' => 'How are you related to :name?',
    'relations' => ['Son', 'Daughter', 'Wife', 'Husband', 'Grandson', 'Granddaughter', 'Brother', 'Sister', 'Nephew'],
    'relation_other' => 'Or write it here',
    'join_privacy' => 'This family will see your name, relation and the last three digits of your phone. Nobody else will.',
    'join_send' => 'Ask to join',
    'join_name_required' => 'Enter your name.',
    'join_relation_required' => 'Choose or write how you are related.',
    'join_long' => 'Make it a little shorter.',
    'join_too_many' => 'You already have 5 requests waiting. Try again when one is answered.',
    'join_too_soon' => 'You cannot ask this page again yet. Try later.',
    'join_closed_title' => 'This link no longer works',
    'join_closed' => 'It has been used, or 14 days have passed. Ask the person who sent it for a new one.',
    'wait_title' => 'Please wait a little',
    'wait_invited' => 'The page opens as soon as :name says yes.',
    'wait_asked' => 'You join as soon as the person who looks after the page says yes.',
    'wait_no_sms' => 'We do not send any SMS. If it is urgent, tell them yourself.',
    'wait_tell' => 'Tell them on WhatsApp',
    'wait_message' => 'I asked to join the page of :name on OtitBD. Please open "My pages" and have a look.',

    'members_link' => 'Family',
    'add_link' => 'Add photos or a memory',
    'add_title' => 'Add photos and a memory',
    'add_wait_note' => 'The family sees what you add straight away. Others see it once the person who looks after the page agrees.',
    'given_by' => 'From :name',
    'given_by_you' => 'From you',
    'family_only' => 'Family only',
    'stories_heading' => 'Family memories',
    'story_heading' => 'Your memory',
    'story_label' => 'Write what you remember',
    'story_show_name' => 'Show everyone my name and relation under it',
    'story_show_name_hint' => 'If not ticked, others see "A family member".',
    'story_save' => 'Save the memory',
    'story_saved' => 'Your memory was saved.',
    'story_waits' => 'Your memory was saved. Only the family sees it for now.',
    'story_remove' => 'Delete the memory',
    'story_remove_confirm' => 'Delete this memory? It cannot be brought back.',
    'story_required' => 'Write something.',
    'story_long' => 'Keep it within 5000 characters.',

    'approve_title' => 'Look and decide',
    'approve_none' => 'Nothing is waiting.',
    'approve_consent' => 'If a living person is in a photo, ask them first.',
    'approve_everyone' => 'Show everyone',
    'approve_family' => 'Family only',
    'approve_remove' => 'Delete',
    'approve_remove_confirm' => 'Delete this? It cannot be brought back.',
    'approve_all' => 'Show all of them to everyone',
    'approve_named' => 'Everyone will see their name under it.',
    'approve_unnamed' => 'It will be signed "A family member".',
    'approve_stories' => 'All memories',
    'now_everyone' => 'Anyone who opens the page sees it',

    'hand_title' => 'Give this page to someone else',
    'hand_who' => 'Who will you give the page to?',
    'hand_other' => 'Someone else',
    'hand_phone' => 'Their mobile number',
    'hand_next' => 'Continue',
    'hand_choose' => 'Choose who to give it to.',
    'hand_phone_own' => 'This is your own number.',
    'hand_confirm' => 'Give it to :name?',
    'hand_changes' => 'What changes',
    'hand_changes_list' => [
        'They look after the page. They decide what it says and who can see it.',
        'You stay as a family member. You can add photos and a memory.',
    ],
    'hand_stays' => 'What stays the same',
    'hand_stays_list' => ['All photos, memories and family members', 'The money given to keep the page'],
    'hand_until' => 'The page stays yours until they accept. You can take it back before then.',
    'hand_send' => 'Give it to :name',
    'hand_waiting' => 'Waiting for :name',
    'hand_still_yours' => 'The page is yours until they accept.',
    'hand_tell' => 'We do not send any SMS, so please tell them. They will see it when they log in to OtitBD and open "My pages".',
    'hand_message' => 'I would like you to look after the memorial page of :name on OtitBD. Log in with this mobile number and open "My pages": :url',
    'hand_expires' => 'If there is no answer in 30 days, this ends by itself.',
    'hand_cancel' => 'Take it back',
    'offer' => ':from would like you to look after this page. If you accept, they stay as a family member.',
    'offer_accept' => 'Yes, I will look after it',
    'offer_decline' => 'No, thank you',
    'offer_days' => 'You have 30 days to answer.',
    'offer_accepted' => 'You now look after the page of :name.',
    'offer_declined' => 'All right, the page stays as it was.',
    'offer_gone' => 'This request is no longer there.',

    'ask_title' => 'Ask to look after this page',
    'ask_intro' => 'If the person who looks after the page has died or cannot be reached, tell us. We will let them know, then check and decide.',
    'ask_cause' => 'Why?',
    'causes' => ['died' => 'They have died', 'unreachable' => 'They cannot be reached', 'other' => 'Another reason'],
    'ask_reason' => 'Tell us a little more',
    'ask_reason_required' => 'Write a short reason.',
    'ask_send' => 'Send the request',
    'ask_sent' => 'We have your request. One of us is checking it.',
    'ask_waiting' => 'A request for this page is already being checked.',
    'ask_owner' => ':name has asked to look after this page: :cause.',
    'ask_agree' => 'I agree',
    'ask_object' => 'I do not agree',
    'ask_answered' => 'We have your answer.',

    'waiting_people' => '{1} :count person would like to join|[2,*] :count people would like to join',
    'waiting_items' => '{1} :count photo or memory to look at|[2,*] :count photos or memories to look at',
    'moved' => 'One of us has given the page of :name to someone else to look after. You are still a family member.',
    'mail_waiting_subject' => 'Something is waiting on your page',
    'mail_waiting_line' => 'Something from the family is waiting for your answer on a page you look after.',
    'mail_waiting_button' => 'Open my pages',
    'mail_waiting_once' => 'We will not email again until these are dealt with.',
    'mail_moved_subject' => 'Someone else now looks after a page',
    'mail_moved_line' => 'One of us has given a page you looked after to someone else. You stay as a family member.',
];
```

- [ ] **Step 10: Run the tests**

Run: `php artisan test --compact tests/Feature/FamilyAccessTest.php tests/Feature/MyMemorialsTest.php tests/Feature/FamilyMemorialTest.php`
Expected: PASS

- [ ] **Step 11: Check and commit**

```bash
vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse && php artisan test --compact
git add -A && git commit -m "feat: relatives can be members of a memorial page"
```

---

### Task 2: One action that changes an owner

**Files:**
- Create: `app/Enums/{TransferKind,TransferStatus,TransferCause}.php`, `app/Models/MemorialTransfer.php`, `database/factories/MemorialTransferFactory.php`, a migration, `app/Actions/TransferMemorial.php`, `app/Notifications/PageMoved.php`
- Modify: `app/Models/Memorial.php`, `app/Actions/ApproveDeathReport.php`, `app/Actions/DeleteUser.php`, `app/Livewire/Admin/MemorialForm.php`, `resources/views/livewire/admin/memorial-form.blade.php`, `lang/{bn,en}/admin.php`
- Test: `tests/Feature/TransferMemorialTest.php`

**Interfaces:**
- Consumes: `Memorial::members()`, `familyPage()`, `memberOf()`.
- Produces: `TransferMemorial::handle(Memorial $memorial, ?User $to, TransferKind $kind, ?User $by, ?string $reason = null, ?MemorialTransfer $asked = null): bool`; `Memorial::transfers(): HasMany`; `MemorialTransfer::scopeLive()`, `scopeOfferedTo(Builder, User)`, `isFor(User): bool`, `OFFER_DAYS`.

- [ ] **Step 1: Make the files**

```bash
php artisan make:migration create_memorial_transfers_table --no-interaction
php artisan make:test --pest TransferMemorialTest --no-interaction
```

- [ ] **Step 2: Write the failing test**

```php
<?php

use App\Actions\DeleteUser;
use App\Actions\TransferMemorial;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Livewire\Admin\MemorialForm;
use App\Models\MemorialTransfer;
use App\Models\User;
use App\Notifications\PageMoved;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('moves the page, keeps the old owner as a member and writes it down', function () {
    $page = familyPage();
    $old = $page->owner;
    $new = memberOf($page, ['name' => 'নাসরিন আক্তার']);
    $new->update(['name' => null]);

    expect(app(TransferMemorial::class)->handle($page, $new, TransferKind::Owner, $new))->toBeTrue();

    $page->refresh();
    expect($page->owner_id)->toBe($new->id)
        ->and($page->members()->active()->pluck('user_id')->all())->toBe([$old?->id])
        ->and($new->fresh()?->name)->toBe('নাসরিন আক্তার')
        ->and(MemorialTransfer::sole()->only(['from_user_id', 'to_user_id', 'kind', 'status']))
        ->toBe(['from_user_id' => $old?->id, 'to_user_id' => $new->id, 'kind' => TransferKind::Owner, 'status' => TransferStatus::Accepted]);
});

it('does nothing when the owner would not change', function () {
    $page = familyPage();

    expect(app(TransferMemorial::class)->handle($page, $page->owner, TransferKind::Admin, null))->toBeFalse()
        ->and(MemorialTransfer::query()->count())->toBe(0);
});

it('ends every other request on the page and forgets the phone number', function () {
    $page = familyPage();
    $offer = MemorialTransfer::factory()->for($page)->create(['from_user_id' => $page->owner_id, 'to_phone' => '+8801712345678']);

    app(TransferMemorial::class)->handle($page, User::factory()->create(), TransferKind::Admin, null, 'কারণ');

    expect($offer->fresh()?->only(['status', 'to_phone']))->toBe(['status' => TransferStatus::Cancelled, 'to_phone' => null]);
});

describe('an admin', function () {
    beforeEach(fn () => actingAs(User::factory()->create(['is_admin' => true])));

    it('must give a reason to move a page that has an owner', function () {
        $page = familyPage();
        $before = $page->owner_id;

        Livewire::test(MemorialForm::class, ['memorial' => $page])->set('ownerPhone', '01712345678')
            ->call('save')->assertHasErrors('transferReason');

        expect($page->fresh()?->owner_id)->toBe($before)
            ->and(User::query()->where('phone', '+8801712345678')->exists())->toBeFalse();
    });

    it('moves it with a reason, which is kept, and tells the old owner', function () {
        Notification::fake();
        $page = familyPage();
        $old = $page->owner;
        $old?->forceFill(['email' => 'old@example.com', 'email_verified_at' => now()])->save();

        Livewire::test(MemorialForm::class, ['memorial' => $page])->set('ownerPhone', '01712345678')
            ->set('transferReason', 'মালিক মারা গেছেন')->call('save')->assertHasNoErrors();

        expect($page->fresh()?->owner?->phone)->toBe('+8801712345678')
            ->and(MemorialTransfer::sole()->reason)->toBe('মালিক মারা গেছেন')
            ->and(MemorialTransfer::sole()->decided_by)->toBe(auth()->id())
            ->and($page->members()->active()->where('user_id', $old?->id)->exists())->toBeTrue();
        Notification::assertSentTo($old, PageMoved::class);
    });

    it('needs a reason to leave a page with no owner too', function () {
        Livewire::test(MemorialForm::class, ['memorial' => familyPage()])->set('ownerPhone', '')
            ->call('save')->assertHasErrors('transferReason');
    });

    it('needs no reason when the owner stays the same or there was none', function () {
        Livewire::test(MemorialForm::class, ['memorial' => familyPage()])->call('save')->assertHasNoErrors();

        $page = familyPage(['owner_id' => null]);
        Livewire::test(MemorialForm::class, ['memorial' => $page])->set('ownerPhone', '01712345678')->call('save')->assertHasNoErrors();
    });

    it('sees the members first when the owner\'s account is gone, and not before', function () {
        $page = familyPage();
        memberOf($page, ['name' => 'নাসরিন আক্তার']);

        get(route('admin.memorials.edit', $page))->assertDontSee('নাসরিন আক্তার');
        $page->owner?->delete();
        get(route('admin.memorials.edit', $page))->assertSee('নাসরিন আক্তার');
    });
});

it('drops the waiting requests of an account that is deleted', function () {
    $page = familyPage();
    MemorialTransfer::factory()->for($page)->create(['from_user_id' => $page->owner_id]);

    app(DeleteUser::class)->handle($page->owner);

    expect(MemorialTransfer::query()->count())->toBe(0);
});
```

Add to `tests/Feature/DeathReportTest.php`, using that file's own helpers:

```php
it('never makes the person who died a member of their own page', function () {
    $page = ownPageNaming('+8801812345678');
    $report = DeathReport::factory()->create(['memorial_id' => $page->id, 'reporter_id' => heir()->id]);

    app(ApproveDeathReport::class)->handle($report, admin_user());

    expect($page->fresh()?->owner_id)->toBe($report->reporter_id)
        ->and($page->members()->count())->toBe(0);
});
```

- [ ] **Step 3: Run it**

Run: `php artisan test --compact tests/Feature/TransferMemorialTest.php`
Expected: FAIL, `Class "App\Enums\TransferKind" not found`

- [ ] **Step 4: Write the enums, migration, model and factory**

```php
<?php

namespace App\Enums;

/** Why a page changes hands: the owner gave it, a member asked an admin, an admin did it, or a death report. */
enum TransferKind: string
{
    case Owner = 'owner';
    case Request = 'request';
    case Admin = 'admin';
    case Death = 'death';
}
```

```php
<?php

namespace App\Enums;

enum TransferStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Cancelled = 'cancelled';
}
```

```php
<?php

namespace App\Enums;

/** What a member says when asking an admin for a page. */
enum TransferCause: string
{
    case Died = 'died';
    case Unreachable = 'unreachable';
    case Other = 'other';
}
```

Migration:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Every change of a page's owner, asked for or done: who, from, to, when and why. */
    public function up(): void
    {
        Schema::create('memorial_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memorial_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('to_phone', 16)->nullable()->index();
            $table->string('kind', 10);
            $table->string('status', 10);
            $table->string('cause', 12)->nullable();
            $table->text('reason')->nullable();
            $table->string('owner_answer', 10)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['to_user_id', 'status']);
        });

        // One offer and one request at a time for a page, however many taps arrive together.
        DB::statement("CREATE UNIQUE INDEX memorial_transfers_one_pending ON memorial_transfers (memorial_id, kind) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('memorial_transfers');
    }
};
```

`app/Models/MemorialTransfer.php`

```php
<?php

namespace App\Models;

use App\Enums\TransferCause;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use Database\Factories\MemorialTransferFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A page changing hands. While pending it is an owner's offer (to a member, or to a phone
 * number that is forgotten once decided) or a member's request to an admin. Afterwards it is
 * the record of what happened.
 *
 * @property int $id
 * @property int $memorial_id
 * @property int|null $from_user_id
 * @property int|null $to_user_id
 * @property string|null $to_phone
 * @property TransferKind $kind
 * @property TransferStatus $status
 * @property TransferCause|null $cause
 * @property string|null $reason
 * @property string|null $owner_answer
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 */
#[Unguarded]
class MemorialTransfer extends Model
{
    /** @use HasFactory<MemorialTransferFactory> */
    use HasFactory;

    /** An owner's offer ends by itself after this many days. */
    public const OFFER_DAYS = 30;

    /** An admin should wait this long for the owner's answer. */
    public const OWNER_ANSWER_DAYS = 14;

    public const AGREES = 'agrees';

    public const OBJECTS = 'objects';

    /**
     * Still waiting for an answer; an offer older than 30 days is not.
     *
     * @param  Builder<MemorialTransfer>  $query
     * @return Builder<MemorialTransfer>
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', TransferStatus::Pending)
            ->where(fn (Builder $q) => $q->where('kind', '!=', TransferKind::Owner)
                ->orWhere('created_at', '>', now()->subDays(self::OFFER_DAYS)));
    }

    /**
     * Offers made to this person, by account or by their confirmed number.
     *
     * @param  Builder<MemorialTransfer>  $query
     * @return Builder<MemorialTransfer>
     */
    public function scopeOfferedTo(Builder $query, User $user): Builder
    {
        $phone = $user->phone_verified_at !== null ? $user->phone : null;

        return $query->where('kind', TransferKind::Owner)
            ->where(fn (Builder $q) => $q->where('to_user_id', $user->id)
                ->when($phone !== null, fn (Builder $or) => $or->orWhere('to_phone', $phone)));
    }

    public function isFor(User $user): bool
    {
        return $this->to_user_id === $user->id
            || ($this->to_phone !== null && $user->phone_verified_at !== null && $this->to_phone === $user->phone);
    }

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }

    /** @return BelongsTo<User, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function to(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => TransferKind::class,
            'status' => TransferStatus::class,
            'cause' => TransferCause::class,
            'decided_at' => 'datetime',
        ];
    }
}
```

`database/factories/MemorialTransferFactory.php`

```php
<?php

namespace Database\Factories;

use App\Enums\TransferCause;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Models\Memorial;
use App\Models\MemorialTransfer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An owner's offer waiting for an answer; request() is a member asking an admin.
 *
 * @extends Factory<MemorialTransfer>
 */
class MemorialTransferFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'memorial_id' => Memorial::factory()->familyOnly(),
            'kind' => TransferKind::Owner,
            'status' => TransferStatus::Pending,
        ];
    }

    public function request(): static
    {
        return $this->state(['kind' => TransferKind::Request, 'cause' => TransferCause::Died, 'reason' => 'তিনি গত মাসে মারা গেছেন।']);
    }
}
```

In `Memorial`:

```php
    /**
     * Offers, requests and past changes of owner, newest first.
     *
     * @return HasMany<MemorialTransfer, $this>
     */
    public function transfers(): HasMany
    {
        return $this->hasMany(MemorialTransfer::class)->latest('id');
    }
```

- [ ] **Step 5: Write `app/Actions/TransferMemorial.php`**

```php
<?php

namespace App\Actions;

use App\Enums\MemberStatus;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Models\Memorial;
use App\Models\MemorialTransfer;
use App\Models\User;
use App\Notifications\PageMoved;
use Illuminate\Support\Facades\DB;

/**
 * Give a page to another person, or to nobody. The only place an existing page's owner
 * changes. The old owner stays as a family member (never the person the page is about),
 * the new one stops being a plain member, every other request on the page ends, and the
 * change is written down. False when the owner would stay the same.
 *
 * The caller checks who may ask for it.
 */
class TransferMemorial
{
    public function handle(Memorial $memorial, ?User $to, TransferKind $kind, ?User $by, ?string $reason = null, ?MemorialTransfer $asked = null): bool
    {
        return DB::transaction(function () use ($memorial, $to, $kind, $by, $reason, $asked): bool {
            $page = Memorial::query()->lockForUpdate()->findOrFail($memorial->id);
            $from = $page->owner;
            if ($from?->id === $to?->id) {
                return false;
            }

            $page->update(['owner_id' => $to?->id]);

            if ($to !== null) {
                $this->stopBeingMember($page, $to);
            }
            if ($from !== null && $from->id !== $page->subject_user_id) {
                $page->members()->updateOrCreate(['user_id' => $from->id], [
                    'name' => $from->name,
                    'status' => MemberStatus::Active,
                    'decided_by' => $by?->id,
                    'decided_at' => now(),
                ]);
            }

            $decided = [
                'from_user_id' => $from?->id,
                'to_user_id' => $to?->id,
                'to_phone' => null,
                'status' => TransferStatus::Accepted,
                'decided_by' => $by?->id,
                'decided_at' => now(),
            ];
            if ($asked !== null) {
                $asked->update($decided);
            } else {
                $asked = $page->transfers()->create($decided + ['kind' => $kind, 'reason' => $reason]);
            }

            $page->transfers()->where('status', TransferStatus::Pending)->whereKeyNot($asked->id)
                ->update(['status' => TransferStatus::Cancelled, 'to_phone' => null, 'decided_at' => now()]);

            // The caller's copy, so what it checks next is true.
            $memorial->setAttribute('owner_id', $to?->id);
            $memorial->syncOriginalAttribute('owner_id');
            $memorial->unsetRelation('owner');

            if ($from !== null && in_array($kind, [TransferKind::Admin, TransferKind::Request], true)
                && $from->email !== null && $from->email_verified_at !== null) {
                DB::afterCommit(fn () => $from->notify((new PageMoved)->locale(app()->getLocale())));
            }

            return true;
        });
    }

    /** The owner has no member row. Their name moves to the account when that has none. */
    private function stopBeingMember(Memorial $page, User $to): void
    {
        $member = $page->members()->where('user_id', $to->id)->first();
        if ($member === null) {
            return;
        }

        if (blank($to->name) && filled($member->name)) {
            $to->update(['name' => $member->name]);
        }
        $member->delete();
    }
}
```

`app/Notifications/PageMoved.php`

```php
<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells an old owner that an admin gave their page to someone else. Names nobody. */
class PageMoved extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('family.mail_moved_subject'))
            ->greeting(__('auth.mail_greeting'))
            ->line(__('family.mail_moved_line'))
            ->action(__('family.mail_waiting_button'), route('my.memorials'))
            ->salutation(__('auth.mail_salutation'));
    }
}
```

- [ ] **Step 6: Send the other two paths through it**

`ApproveDeathReport`: add `public function __construct(private TransferMemorial $transfer) {}`, delete the `'owner_id' => …` line from `fill([...])`, and after `$memorial->heirs()->delete();` add:

```php
            if ($report->reporter !== null) {
                $this->transfer->handle($memorial, $report->reporter, TransferKind::Death, $admin);
            }
```

with `use App\Enums\TransferKind;`.

`DeleteUser`: before `$user->delete();`

```php
            // Their own offers and requests, and offers made to them, go too. A member's request to an
            // admin stays when the owner leaves; past changes of owner stay, without the name.
            MemorialTransfer::query()->where('status', TransferStatus::Pending)
                ->where(fn ($query) => $query->where('to_user_id', $user->id)
                    ->orWhere(fn ($offer) => $offer->where('kind', TransferKind::Owner)->where('from_user_id', $user->id)))
                ->delete();
```

with the two `use` lines.

`Admin\MemorialForm`:

```php
    /** Why the page moves, asked only when it already has an owner. */
    public string $transferReason = '';
```

Add `'transferReason' => ['nullable', 'string', 'max:1000'],` to the extra rules. Remove `'owner_id' => $this->ownerId(),` from `fill()`. Replace the `$memorial->fill([...])->save();` call with:

```php
        // Together, so a missing reason leaves no half-saved page and no new account.
        DB::transaction(function () use ($memorial, $fields, $sources): void {
            $owner = $this->owner();
            if ($memorial->owner_id !== null && $memorial->owner_id !== $owner?->id && blank($this->transferReason)) {
                throw ValidationException::withMessages(['transferReason' => __('admin.memorial.transfer_reason_required')]);
            }

            $memorial->fill([
                ...$fields,
                'is_living' => $this->isLiving,
                'living_consent_at' => $this->isLiving && $this->livingConsent ? ($memorial->living_consent_at ?? now()) : null,
                'funded_until' => $this->fundedUntil !== '' ? (int) $this->fundedUntil : null,
                'notable_field' => $this->notableField !== '' ? $this->notableField : null,
                'sources' => $sources !== [] ? $sources : null,
            ])->save();

            app(TransferMemorial::class)->handle($memorial, $owner, TransferKind::Admin, Auth::user(), filled($this->transferReason) ? trim($this->transferReason) : null);
        });
```

Rename `ownerId(): ?int` to `owner(): ?User`: return `$owner` instead of `$owner->id`, and `User::query()->firstOrCreate(['phone' => $phone])` without `->id`. Pass the view more data:

```php
    public function render(): View
    {
        $memorial = $this->memorialId !== null ? Memorial::query()->find($this->memorialId) : null;

        return view('livewire.admin.memorial-form', $this->areaOptions() + [
            'hasOwner' => $memorial?->owner_id !== null,
            // Shown only once the owner is gone: who could look after the page next.
            'nextOwners' => $memorial !== null && $memorial->owner_id === null
                ? $memorial->members()->active()->with('user')->get() : collect(),
        ]);
    }
```

Imports: `App\Actions\TransferMemorial`, `App\Enums\TransferKind`, `Illuminate\Support\Facades\Auth`, `Illuminate\Support\Facades\DB`.

In `resources/views/livewire/admin/memorial-form.blade.php`, after the `@error('ownerPhone')` line, inside the same `<div>`:

```blade
            @if ($nextOwners->isNotEmpty())
                <p class="{{ $hint }}">{{ __('admin.memorial.next_owners') }}</p>
                <ul class="flex flex-wrap gap-2">
                    @foreach ($nextOwners as $member)
                        @php($contact = $member->user->phone !== null ? \App\Support\Phone::local($member->user->phone) : $member->user->email)
                        <li><button type="button" wire:click="$set('ownerPhone', {{ Js::from($contact) }})" class="inline-flex min-h-11 cursor-pointer items-center rounded-button border border-sage-mid px-4 text-ui text-sage hover:bg-sage-tint">{{ $member->label() }}@if ($member->relation) · {{ $member->relation }}@endif</button></li>
                    @endforeach
                </ul>
            @endif
            @if ($hasOwner)
                <label for="transfer-reason" class="{{ $label }}">{{ __('admin.memorial.transfer_reason') }}</label>
                <input id="transfer-reason" type="text" maxlength="1000" wire:model="transferReason" class="{{ $field }}" @error('transferReason') aria-invalid="true" @enderror>
                @error('transferReason') <p class="{{ $error }}">{{ $message }}</p> @enderror
            @endif
```

Add to `'memorial'` in `lang/bn/admin.php` / `lang/en/admin.php`:

```php
        'transfer_reason' => 'মালিক বদলালে কারণ লিখুন',
        'transfer_reason_required' => 'এই পাতার মালিক আছেন। কেন বদলাচ্ছেন, লিখুন।',
        'next_owners' => 'মালিকের অ্যাকাউন্ট আর নেই। পরিবারের যাঁরা যোগ দিয়েছেন:',
```

```php
        'transfer_reason' => 'If the owner changes, why?',
        'transfer_reason_required' => 'This page has an owner. Write why you are changing it.',
        'next_owners' => 'The owner\'s account is gone. Family members who have joined:',
```

- [ ] **Step 7: Run the tests**

Run: `php artisan test --compact tests/Feature/TransferMemorialTest.php tests/Feature/AdminMemorialTest.php tests/Feature/DeathReportTest.php tests/Feature/DeathClaimTest.php`
Expected: PASS

- [ ] **Step 8: Check and commit**

```bash
vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse && php artisan test --compact
git add -A && git commit -m "feat: one recorded way for a page to change owner"
```

---

### Task 3: The owner hands over the page

**Files:**
- Create: `app/Actions/AcceptPageOffer.php`, `app/Livewire/HandOver.php`, `app/Http/Controllers/PageOfferController.php`, `resources/views/family/hand-over.blade.php`, `resources/views/livewire/hand-over.blade.php`
- Modify: `app/Policies/MemorialPolicy.php`, `routes/web.php`, `MyMemorialsController.php`, `my-memorials.blade.php`, `memorial-editor.blade.php`
- Test: `tests/Feature/HandOverTest.php`

**Interfaces:**
- Consumes: `TransferMemorial::handle()`, `MemorialTransfer::live()`, `offeredTo()`, `isFor()`.
- Produces: policy ability `transfer`; `AcceptPageOffer::handle(MemorialTransfer $offer, User $user): bool`; routes `memorials.hand-over`, `offers.accept`, `offers.decline`.

- [ ] **Step 1: Write the failing test** `tests/Feature/HandOverTest.php`

```php
<?php

use App\Actions\AcceptPageOffer;
use App\Enums\TransferStatus;
use App\Livewire\HandOver;
use App\Models\Memorial;
use App\Models\MemorialTransfer;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

/** An offer waiting on a page, made by its owner. */
function offerOn(Memorial $page, User $to): MemorialTransfer
{
    return MemorialTransfer::factory()->for($page)->create(['from_user_id' => $page->owner_id, 'to_user_id' => $to->id]);
}

it('offers the page to a phone number and moves nothing yet', function () {
    $page = familyPage();
    actingAs($page->owner);

    Livewire::test(HandOver::class, ['memorial' => $page])
        ->set('choice', 'phone')->set('phone', '০১৭১২৩৪৫৬৭৮')
        ->call('next')->assertHasNoErrors()->assertSet('confirming', true)
        ->call('send')->assertSee(__('family.hand_still_yours'));

    expect(MemorialTransfer::sole()->to_phone)->toBe('+8801712345678')
        ->and(MemorialTransfer::sole()->to_user_id)->toBeNull()
        ->and($page->fresh()?->owner_id)->toBe($page->owner_id);
});

it('says the same whether or not the number has an account', function () {
    User::factory()->create(['phone' => '+8801712345678', 'name' => 'গোপন নাম']);
    $page = familyPage();
    actingAs($page->owner);

    Livewire::test(HandOver::class, ['memorial' => $page])
        ->set('choice', 'phone')->set('phone', '01712345678')->call('next')->call('send')
        ->assertHasNoErrors()->assertDontSee('গোপন নাম')->assertSee('০১৭১২৩৪৫৬৭৮');
});

it('offers the page to a member of this page only', function () {
    $page = familyPage();
    $member = memberOf($page);
    $stranger = memberOf(familyPage());
    actingAs($page->owner);

    Livewire::test(HandOver::class, ['memorial' => $page])->set('choice', (string) $stranger->id)->call('next')->assertHasErrors('choice');
    Livewire::test(HandOver::class, ['memorial' => $page])->set('choice', (string) $member->id)->call('next')->call('send');

    expect(MemorialTransfer::sole()->to_user_id)->toBe($member->id);
});

it('refuses a bad number and the owner\'s own', function () {
    $page = familyPage();
    actingAs($page->owner);

    foreach (['12345', (string) $page->owner?->phone] as $typed) {
        Livewire::test(HandOver::class, ['memorial' => $page])->set('choice', 'phone')->set('phone', $typed)->call('next')->assertHasErrors('phone');
    }
});

it('keeps one offer at a time, and lets the owner take it back', function () {
    $page = familyPage();
    offerOn($page, memberOf($page));
    actingAs($page->owner);

    Livewire::test(HandOver::class, ['memorial' => $page])->set('choice', 'phone')->set('phone', '01712345678')->call('send');
    expect(MemorialTransfer::query()->count())->toBe(1);

    Livewire::test(HandOver::class, ['memorial' => $page])->call('cancel');
    expect(MemorialTransfer::sole()->status)->toBe(TransferStatus::Cancelled);
});

it('shows the offer under my pages and moves the page on yes', function () {
    $page = familyPage(['name_bn' => 'আব্দুল মালেক']);
    $old = $page->owner;
    $new = User::factory()->create(['phone' => '+8801712345678']);
    $offer = MemorialTransfer::factory()->for($page)->create(['from_user_id' => $old?->id, 'to_phone' => '+8801712345678']);
    actingAs($new);

    get(route('my.memorials'))->assertSee('আব্দুল মালেক')->assertSee(__('family.offer_accept'));
    post(route('offers.accept', $offer))->assertRedirect(route('my.memorials'));

    expect($page->fresh()?->owner_id)->toBe($new->id)
        ->and($page->members()->active()->pluck('user_id')->all())->toBe([$old?->id])
        ->and($offer->fresh()?->to_phone)->toBeNull();
});

it('leaves the page alone on no', function () {
    $page = familyPage();
    $member = memberOf($page);
    $offer = offerOn($page, $member);
    actingAs($member);

    post(route('offers.decline', $offer))->assertRedirect(route('my.memorials'));

    expect($offer->fresh()?->status)->toBe(TransferStatus::Declined)->and($page->fresh()?->owner_id)->toBe($page->owner_id);
});

it('can be accepted only by the chosen person, with a confirmed number', function () {
    $page = familyPage();
    $offer = MemorialTransfer::factory()->for($page)->create(['from_user_id' => $page->owner_id, 'to_phone' => '+8801712345678']);

    actingAs(User::factory()->create());
    post(route('offers.accept', $offer))->assertNotFound();
    post(route('offers.decline', $offer))->assertNotFound();
    actingAs(User::factory()->create(['phone' => '+8801712345678', 'phone_verified_at' => null]));
    post(route('offers.accept', $offer))->assertNotFound();

    expect($page->fresh()?->owner_id)->toBe($page->owner_id);
});

it('cannot be accepted once cancelled, expired, already accepted, or after the owner changed', function () {
    $page = familyPage();
    $member = memberOf($page);
    $accept = app(AcceptPageOffer::class);

    $offer = offerOn($page, $member);
    $offer->update(['status' => TransferStatus::Cancelled]);
    expect($accept->handle($offer, $member))->toBeFalse();

    $offer = offerOn($page, $member);
    travel(31)->days();
    expect($accept->handle($offer, $member))->toBeFalse();
    $offer->update(['status' => TransferStatus::Cancelled]);

    $offer = offerOn($page, $member);
    $page->update(['owner_id' => User::factory()->create()->id]);
    expect($accept->handle($offer, $member))->toBeFalse();
    $offer->update(['status' => TransferStatus::Cancelled]);

    $offer = offerOn($page->refresh(), $member);
    expect($accept->handle($offer, $member))->toBeTrue()->and($accept->handle($offer, $member))->toBeFalse();
});

it('allows a new offer after the old one expired', function () {
    $page = familyPage();
    offerOn($page, memberOf($page));
    travel(31)->days();
    actingAs($page->owner);

    Livewire::test(HandOver::class, ['memorial' => $page])->set('choice', 'phone')->set('phone', '01712345678')->call('next')->call('send');

    expect(MemorialTransfer::query()->live()->sole()->to_phone)->toBe('+8801712345678');
});

it('is closed to members, strangers and an own page while alive', function () {
    $page = familyPage();
    actingAs(memberOf($page));
    get(route('memorials.hand-over', $page))->assertNotFound();
    Livewire::test(HandOver::class, ['memorial' => $page])->assertForbidden();

    $me = User::factory()->create();
    $own = Memorial::factory()->living()->familyOnly()->create(['owner_id' => $me->id, 'subject_user_id' => $me->id]);
    actingAs($me);
    get(route('memorials.hand-over', $own))->assertNotFound();
});
```

- [ ] **Step 2: Run it**

Run: `php artisan test --compact tests/Feature/HandOverTest.php`
Expected: FAIL, `Class "App\Livewire\HandOver" not found`

- [ ] **Step 3: Policy, action, controller and routes**

`MemorialPolicy`:

```php
    /** Give the page to someone else. An own page while alive goes to an heir instead. */
    public function transfer(User $user, Memorial $memorial): bool
    {
        return $this->owns($user, $memorial) && $memorial->takesMembers();
    }
```

`app/Actions/AcceptPageOffer.php`

```php
<?php

namespace App\Actions;

use App\Enums\TransferKind;
use App\Models\Memorial;
use App\Models\MemorialTransfer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The chosen person takes over a page. False when the offer is not theirs, has ended, or
 * the page has changed hands since it was made.
 */
class AcceptPageOffer
{
    public function __construct(private TransferMemorial $transfer) {}

    public function handle(MemorialTransfer $offer, User $user): bool
    {
        return DB::transaction(function () use ($offer, $user): bool {
            // The page first, always: two acceptances at once wait for each other here.
            $memorial = Memorial::query()->lockForUpdate()->find($offer->memorial_id);
            $offer = MemorialTransfer::query()->live()->where('kind', TransferKind::Owner)->lockForUpdate()->find($offer->id);

            if ($memorial === null || $offer === null || ! $offer->isFor($user)
                || ! $memorial->takesMembers() || $memorial->owner_id !== $offer->from_user_id) {
                return false;
            }

            return $this->transfer->handle($memorial, $user, TransferKind::Owner, $user, asked: $offer);
        });
    }
}
```

`app/Http/Controllers/PageOfferController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Actions\AcceptPageOffer;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Models\MemorialTransfer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The person offered a page answers. Anyone else is told there is nothing here. */
class PageOfferController extends Controller
{
    public function accept(Request $request, MemorialTransfer $transfer, AcceptPageOffer $accept): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $transfer->isFor($user), 404);

        $done = $accept->handle($transfer, $user);

        return redirect()->route('my.memorials')->with('status', $done
            ? __('family.offer_accepted', ['name' => $transfer->memorial->name]) : __('family.offer_gone'));
    }

    public function decline(Request $request, MemorialTransfer $transfer): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $transfer->isFor($user), 404);

        $declined = MemorialTransfer::query()->live()->whereKey($transfer->id)->where('kind', TransferKind::Owner)
            ->update(['status' => TransferStatus::Declined, 'to_phone' => null, 'decided_by' => $user->id, 'decided_at' => now()]);

        return redirect()->route('my.memorials')->with('status', __($declined > 0 ? 'family.offer_declined' : 'family.offer_gone'));
    }
}
```

`isFor()` is also true for a member's own request to an admin (`to_user_id`), which is why both paths check `kind`.

Routes, in the `auth` group of `routes/web.php`:

```php
    Route::get('/m/{memorial}/hand-over', [MemorialController::class, 'handOver'])->name('memorials.hand-over');
    Route::post('/my/offers/{transfer}/accept', [PageOfferController::class, 'accept'])->name('offers.accept');
    Route::post('/my/offers/{transfer}/decline', [PageOfferController::class, 'decline'])->name('offers.decline');
```

`MemorialController`:

```php
    public function handOver(Memorial $memorial): View
    {
        abort_if(Gate::denies('transfer', $memorial), 404);

        return view('family.hand-over', ['memorial' => $memorial]);
    }
```

- [ ] **Step 4: Write `app/Livewire/HandOver.php`**

```php
<?php

namespace App\Livewire;

use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\MemorialTransfer;
use App\Support\Phone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The owner gives the page to a member or to a mobile number: choose, look once more, then
 * wait for a yes. A number is treated the same whether or not it has an account, so this
 * screen never shows who has one.
 */
class HandOver extends Component
{
    #[Locked]
    public int $memorialId;

    /** A member's account id, or "phone". */
    public string $choice = '';

    public string $phone = '';

    public bool $confirming = false;

    /** Who was chosen, for the last look. */
    #[Locked]
    public string $chosen = '';

    public function mount(Memorial $memorial): void
    {
        Gate::authorize('transfer', $memorial);

        $this->memorialId = $memorial->id;
    }

    public function next(): void
    {
        $this->chosen = $this->target($this->memorial())['label'];
        $this->confirming = true;
    }

    public function back(): void
    {
        $this->confirming = false;
    }

    public function send(): void
    {
        // If the person can no longer be chosen, the error shows beside the choices.
        $this->confirming = false;

        DB::transaction(function (): void {
            $memorial = $this->memorial(lock: true);
            if ($this->offer($memorial) !== null) {
                return;
            }
            $target = $this->target($memorial);

            // An expired offer is still "pending" in the table and would hold the one place.
            $memorial->transfers()->where('kind', TransferKind::Owner)->where('status', TransferStatus::Pending)
                ->update(['status' => TransferStatus::Cancelled, 'to_phone' => null, 'decided_at' => now()]);

            $memorial->transfers()->create([
                'from_user_id' => Auth::id(),
                'to_user_id' => $target['user_id'],
                'to_phone' => $target['phone'],
                'kind' => TransferKind::Owner,
                'status' => TransferStatus::Pending,
            ]);
        });

        $this->reset('choice', 'phone', 'chosen');
    }

    public function cancel(): void
    {
        $this->memorial()->transfers()->where('kind', TransferKind::Owner)->where('status', TransferStatus::Pending)
            ->update(['status' => TransferStatus::Cancelled, 'to_phone' => null, 'decided_by' => Auth::id(), 'decided_at' => now()]);
    }

    public function render(): View
    {
        $memorial = $this->memorial();
        $offer = $this->offer($memorial);
        $members = $memorial->members()->active()->get();

        return view('livewire.hand-over', [
            'memorial' => $memorial,
            'members' => $members,
            'offer' => $offer,
            'targetName' => match (true) {
                $offer === null => $this->chosen,
                $offer->to_phone !== null => Phone::local($offer->to_phone),
                default => $members->firstWhere('user_id', $offer->to_user_id)?->label() ?? __('family.someone'),
            },
        ]);
    }

    /**
     * @return array{user_id: int|null, phone: string|null, label: string}
     *
     * @throws ValidationException when nobody, or nobody possible, is chosen
     */
    private function target(Memorial $memorial): array
    {
        if ($this->choice === 'phone') {
            $phone = Phone::toE164($this->phone);
            if ($phone === null) {
                throw ValidationException::withMessages(['phone' => __('heirs.phone_invalid')]);
            }
            if ($phone === Auth::user()?->phone) {
                throw ValidationException::withMessages(['phone' => __('family.hand_phone_own')]);
            }

            return ['user_id' => null, 'phone' => $phone, 'label' => Phone::local($phone)];
        }

        $member = ctype_digit($this->choice)
            ? $memorial->members()->active()->where('user_id', (int) $this->choice)->first() : null;
        if (! $member instanceof MemorialMember) {
            throw ValidationException::withMessages(['choice' => __('family.hand_choose')]);
        }

        return ['user_id' => $member->user_id, 'phone' => null, 'label' => $member->label()];
    }

    private function offer(Memorial $memorial): ?MemorialTransfer
    {
        return $memorial->transfers()->live()->where('kind', TransferKind::Owner)->first();
    }

    /** The page, checked again on every call. */
    private function memorial(bool $lock = false): Memorial
    {
        $memorial = Memorial::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($this->memorialId);
        Gate::authorize('transfer', $memorial);

        return $memorial;
    }
}
```

- [ ] **Step 5: Write the views.** Match `design/family-members/07`, `08`, `09`.

`resources/views/family/hand-over.blade.php`

```blade
<x-layouts.app :title="__('family.hand_title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <livewire:hand-over :memorial="$memorial" />
        </div>
    </div>
</x-layouts.app>
```

`resources/views/livewire/hand-over.blade.php`

```blade
@php
    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised disabled:cursor-wait disabled:opacity-70';
    $outline = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid px-6 text-ui font-medium text-sage hover:bg-sage-tint';
    $quiet = 'inline-flex min-h-11 cursor-pointer items-center self-center text-ui text-sage underline underline-offset-4';
    $error = 'text-meta leading-[1.6] text-gold';
    $h1 = 'text-center font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl';
@endphp
<div class="flex flex-col gap-6">
    @if ($offer)
        @php($message = __('family.hand_message', ['name' => $memorial->name, 'url' => route('my.memorials')]))
        <div class="flex flex-col gap-1 text-center">
            <h1 class="{{ $h1 }}">@digits(__('family.hand_waiting', ['name' => $targetName]))</h1>
            <p class="leading-[1.7]">{{ __('family.hand_still_yours') }}</p>
        </div>
        <div class="glass sheet flex flex-col gap-4">
            <p class="leading-[1.7]">{{ __('family.hand_tell') }}</p>
            <a href="https://wa.me/{{ $offer->to_phone ? ltrim($offer->to_phone, '+') : '' }}?text={{ rawurlencode($message) }}" target="_blank" rel="noopener noreferrer" class="{{ $main }}">{{ __('family.wait_tell') }}</a>
        </div>
        <div class="glass sheet flex flex-col gap-4">
            <p class="leading-[1.7]">{{ __('family.hand_expires') }}</p>
            <button type="button" wire:click="cancel" class="{{ $outline }}">{{ __('family.hand_cancel') }}</button>
        </div>
    @elseif ($confirming)
        <div class="flex flex-col gap-1 text-center">
            <h1 class="{{ $h1 }}">@digits(__('family.hand_confirm', ['name' => $targetName]))</h1>
            <p class="leading-[1.7]">{{ __('family.join_page', ['name' => $memorial->name]) }}</p>
        </div>
        <div class="glass sheet flex flex-col gap-5">
            @foreach (['hand_changes', 'hand_stays'] as $part)
                <section class="flex flex-col gap-2">
                    <h2 class="font-serif text-xl font-medium text-ink">{{ __("family.$part") }}</h2>
                    <ul class="flex list-disc flex-col gap-2 pl-5 leading-[1.7]">
                        @foreach (__("family.{$part}_list") as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
        <p class="rounded-card bg-sage-tint p-4 leading-[1.7]">{{ __('family.hand_until') }}</p>
        <button type="button" wire:click="send" wire:loading.attr="disabled" class="{{ $main }}">@digits(__('family.hand_send', ['name' => $targetName]))</button>
        <button type="button" wire:click="back" class="{{ $quiet }}">{{ __('family.back') }}</button>
    @else
        <div class="flex flex-col gap-1 text-center">
            <h1 class="{{ $h1 }}">{{ __('family.hand_who') }}</h1>
            <p class="leading-[1.7]">{{ $memorial->name }} <x-life-years :memorial="$memorial" class="before:content-['·_']" /></p>
        </div>
        <form wire:submit="next" novalidate class="flex flex-col gap-5">
            <fieldset class="glass sheet flex min-w-0 flex-col">
                <legend class="sr-only">{{ __('family.hand_who') }}</legend>
                @foreach ($members as $member)
                    <label class="flex min-h-16 cursor-pointer items-center justify-between gap-4 border-b border-line">
                        <span class="flex flex-col">
                            <span class="font-serif text-lg font-medium text-ink">{{ $member->label() }}</span>
                            <span class="text-meta text-muted">{{ $member->relation }}</span>
                        </span>
                        <input type="radio" wire:model="choice" value="{{ $member->user_id }}" class="size-6 shrink-0 accent-sage">
                    </label>
                @endforeach
                <label class="flex min-h-14 cursor-pointer items-center justify-between gap-4 text-ui font-medium text-ink">
                    {{ __('family.hand_other') }}
                    <input type="radio" wire:model="choice" value="phone" class="size-6 shrink-0 accent-sage">
                </label>
                <label for="hand-phone" class="text-label font-medium text-ink">{{ __('family.hand_phone') }}</label>
                <input id="hand-phone" type="tel" inputmode="tel" autocomplete="off" wire:model="phone" x-on:input="$wire.choice = 'phone'" placeholder="@digits('01XXXXXXXXX')"
                    class="mt-2 h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink aria-invalid:border-gold"
                    @error('phone') aria-invalid="true" aria-describedby="hand-phone-error" @enderror>
                @error('phone') <p id="hand-phone-error" class="mt-2 {{ $error }}">@digits($message)</p> @enderror
                @error('choice') <p role="alert" class="mt-2 {{ $error }}">{{ $message }}</p> @enderror
            </fieldset>
            <button type="submit" class="{{ $main }}">{{ __('family.hand_next') }}</button>
        </form>
        <a href="{{ route('memorials.edit', $memorial) }}" class="{{ $quiet }}">{{ __('family.back') }}</a>
    @endif
</div>
```

- [ ] **Step 6: Link it, and show the offer.** In `resources/views/memorial-editor.blade.php`, after `<livewire:message-moderation … />`:

```blade
                    @can('transfer', $memorial)
                        <a href="{{ route('memorials.hand-over', $memorial) }}" class="inline-flex min-h-11 items-center self-start text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('family.hand_title') }}</a>
                    @endcan
```

`MyMemorialsController` view data (with `use App\Models\MemorialTransfer;`):

```php
            'offers' => MemorialTransfer::query()->live()->offeredTo($user)->with(['memorial', 'from'])->latest('id')->get(),
```

`my-memorials.blade.php`, before `@if ($heirOf->isNotEmpty())`:

```blade
            @if (session('status'))
                <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ session('status') }}</p>
            @endif

            @foreach ($offers as $offer)
                <section class="glass sheet flex flex-col gap-3" aria-labelledby="offer-{{ $offer->id }}">
                    <h2 id="offer-{{ $offer->id }}" class="font-serif text-xl font-medium text-ink">{{ $offer->memorial->name }}</h2>
                    <x-life-years :memorial="$offer->memorial" class="text-meta text-muted" />
                    <p class="leading-[1.7]">{{ __('family.offer', ['from' => $offer->from?->name ?: __('family.someone')]) }}</p>
                    <form method="POST" action="{{ route('offers.accept', $offer) }}">@csrf
                        <button type="submit" class="inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark">{{ __('family.offer_accept') }}</button>
                    </form>
                    <form method="POST" action="{{ route('offers.decline', $offer) }}">@csrf
                        <button type="submit" class="inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid px-6 text-ui font-medium text-sage hover:bg-sage-tint">{{ __('family.offer_decline') }}</button>
                    </form>
                    <p class="text-center text-meta text-muted">{{ __('family.offer_days') }}</p>
                </section>
            @endforeach
```

- [ ] **Step 7: Run the tests**

Run: `php artisan test --compact tests/Feature/HandOverTest.php tests/Feature/MyMemorialsTest.php`
Expected: PASS

- [ ] **Step 8: Check and commit**

```bash
npm run build && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse && php artisan test --compact
git add -A && git commit -m "feat: an owner can hand their page to someone else"
```

---

### Task 4: Joining by invitation

**Files:**
- Create: a migration, `app/Models/MemorialInvite.php`, `app/Actions/JoinFamily.php`, `app/Http/Controllers/JoinController.php`, `app/Livewire/FamilyManager.php`, `resources/views/family/{members,join,join-closed,join-waiting}.blade.php`, `resources/views/livewire/family-manager.blade.php`
- Modify: `MemorialPolicy.php`, `MemorialController.php`, `routes/web.php`
- Test: `tests/Feature/JoinByInviteTest.php`

**Interfaces:**
- Produces: `MemorialInvite::issue(Memorial $memorial, User $by): string` (the raw token), `MemorialInvite::usable(string $token): ?MemorialInvite`; `JoinFamily::handle(Memorial $memorial, User $user, string $name, string $relation, ?MemorialInvite $invite = null): string`, one of `JoinFamily::WAITING|ALREADY|CLOSED|TOO_MANY|TOO_SOON`; policy abilities `seeFamily`, `invite`, `manageMembers`, `confirmMember`; `FamilyManager` with `invite()`, `confirm(int $id)`, `decline(int $id)`; routes `memorials.members`, `family.join`, `family.join.store`, `family.waiting`.

- [ ] **Step 1: Write the failing test** `tests/Feature/JoinByInviteTest.php`

```php
<?php

use App\Enums\MemberStatus;
use App\Livewire\FamilyManager;
use App\Models\Memorial;
use App\Models\MemorialInvite;
use App\Models\MemorialMember;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

/** @return array<string, string> */
function joinFields(): array
{
    return ['name' => 'ইমরান চৌধুরী', 'relation' => 'নাতি'];
}

it('stores only a hash of the link\'s secret', function () {
    $page = familyPage();
    $token = MemorialInvite::issue($page, $page->owner);

    expect(MemorialInvite::sole()->token_hash)->toBe(hash('sha256', $token))
        ->and(MemorialInvite::sole()->toJson())->not->toContain($token);
});

it('names nobody in the title, which WhatsApp shows as the preview', function () {
    $page = familyPage(['name_bn' => 'আব্দুল মালেক']);
    $page->owner?->update(['name' => 'নাসরিন আক্তার']);

    $html = get(route('family.join', MemorialInvite::issue($page, $page->owner)))->assertOk()
        ->assertSee('নাসরিন আক্তার')->assertSee('content="noindex"', false)->getContent();

    expect(preg_match('#<head>(.*?)</head>#s', (string) $html, $head))->toBe(1)
        ->and($head[1])->not->toContain('আব্দুল মালেক')
        ->and($head[1])->not->toContain('নাসরিন');
});

it('brings a guest back to the link after they sign in', function () {
    $page = familyPage();
    $url = route('family.join', MemorialInvite::issue($page, $page->owner));

    get($url)->assertSessionHas('url.intended', $url);
});

it('lets nobody in until the inviter or the owner says yes', function () {
    $page = familyPage();
    $inviter = memberOf($page);
    $cousin = User::factory()->create(['phone' => '+8801712345456']);
    $token = MemorialInvite::issue($page, $inviter);

    actingAs($cousin);
    post(route('family.join.store', $token), joinFields())->assertRedirect();
    get(route('memorials.show', $page))->assertNotFound();

    actingAs($inviter);
    $waiting = MemorialMember::query()->pending()->sole();
    Livewire::test(FamilyManager::class, ['memorial' => $page])->assertSee('ইমরান চৌধুরী')->assertSee('৪৫৬')->assertDontSee('০১৭১২৩৪৫৪৫৬')
        ->call('confirm', $waiting->id);

    actingAs($cousin);
    get(route('memorials.show', $page))->assertOk();
});

it('works once', function () {
    $page = familyPage();
    $token = MemorialInvite::issue($page, $page->owner);
    actingAs(User::factory()->create());
    post(route('family.join.store', $token), joinFields());

    actingAs(User::factory()->create());
    get(route('family.join', $token))->assertNotFound()->assertSee(__('family.join_closed_title'));
    post(route('family.join.store', $token), joinFields())->assertNotFound();
    expect(MemorialMember::query()->count())->toBe(1);
});

it('stops after 14 days, when altered, or when the inviter is no longer family', function () {
    $page = familyPage();
    $inviter = memberOf($page);
    $old = MemorialInvite::issue($page, $page->owner);
    get(route('family.join', $old.'x'))->assertNotFound();
    travel(15)->days();
    get(route('family.join', $old))->assertNotFound();

    $token = MemorialInvite::issue($page, $inviter);
    $page->members()->where('user_id', $inviter->id)->update(['status' => MemberStatus::Declined]);
    get(route('family.join', $token))->assertNotFound();
});

it('needs a name and a relation, and takes one written by hand', function () {
    $page = familyPage();
    $token = MemorialInvite::issue($page, $page->owner);
    actingAs(User::factory()->create());

    post(route('family.join.store', $token), [])->assertSessionHasErrors(['name', 'relation']);
    post(route('family.join.store', $token), ['name' => 'রিনা', 'relation_other' => 'ভাইয়ের মেয়ে'])->assertSessionHasNoErrors();

    expect(MemorialMember::sole()->relation)->toBe('ভাইয়ের মেয়ে');
});

it('sends someone already in the family straight to the page', function () {
    $page = familyPage();
    $token = MemorialInvite::issue($page, $page->owner);
    actingAs(memberOf($page));

    post(route('family.join.store', $token), joinFields())->assertRedirect(route('memorials.show', $page));
    expect(MemorialInvite::usable($token))->not->toBeNull();
});

it('does not let another member confirm someone they did not invite', function () {
    $page = familyPage();
    $waiting = MemorialMember::factory()->for($page)->pending()->create(['invited_by' => $page->owner_id]);
    actingAs(memberOf($page));

    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('confirm', $waiting->id)->assertForbidden();
    expect($waiting->fresh()?->status)->toBe(MemberStatus::Pending);
});

it('will not touch a request on another page', function () {
    $page = familyPage();
    $other = MemorialMember::factory()->for(familyPage())->pending()->create();
    actingAs($page->owner);

    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('confirm', $other->id);
    expect($other->fresh()?->status)->toBe(MemberStatus::Pending);
});

it('gives a member a link to send, and nobody else', function () {
    $page = familyPage();
    actingAs(memberOf($page));
    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('invite')->assertSee('wa.me');
    expect(MemorialInvite::query()->count())->toBe(1);

    actingAs(User::factory()->create());
    get(route('memorials.members', $page))->assertNotFound();
    Livewire::test(FamilyManager::class, ['memorial' => $page])->assertForbidden();
});

it('shows the waiting screen only to the person waiting', function () {
    $page = familyPage();
    $waiting = MemorialMember::factory()->for($page)->pending()->create();

    actingAs($waiting->user);
    get(route('family.waiting', $waiting))->assertOk();
    actingAs(User::factory()->create());
    get(route('family.waiting', $waiting))->assertNotFound();
});

it('leaves only the owner to let back in someone who was removed', function () {
    $page = familyPage();
    $inviter = memberOf($page);
    $removed = memberOf($page, ['name' => 'রিনা', 'status' => MemberStatus::Declined, 'decided_by' => $page->owner_id, 'decided_at' => now()]);
    $row = $page->members()->where('user_id', $removed->id)->sole();

    actingAs($removed);
    post(route('family.join.store', MemorialInvite::issue($page, $inviter)), ['name' => 'রিনা', 'relation' => 'বোন']);
    get(route('family.waiting', $row))->assertSee(__('family.wait_asked'));

    actingAs($inviter);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->assertDontSee('রিনা')->call('confirm', $row->id)->assertForbidden();
    actingAs($page->owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->assertSee('রিনা')->call('confirm', $row->id);
    expect($row->fresh()?->status)->toBe(MemberStatus::Active);
});

it('links the family list from the page, for the family only', function () {
    $page = familyPage(['visibility' => 'public']);
    $link = route('memorials.members', $page);

    get(route('memorials.show', $page))->assertDontSee($link);
    actingAs(memberOf($page));
    get(route('memorials.show', $page))->assertSee($link);
    actingAs($page->owner);
    get(route('memorials.show', $page))->assertSee($link);
});

it('cannot invite to a page without an owner', function () {
    $page = familyPage();
    $member = memberOf($page);
    $page->owner?->delete();
    actingAs($member);

    Livewire::test(FamilyManager::class, ['memorial' => Memorial::query()->findOrFail($page->id)])->call('invite')->assertForbidden();
});
```

- [ ] **Step 2: Run it**

Run: `php artisan test --compact tests/Feature/JoinByInviteTest.php`
Expected: FAIL, `Class "App\Models\MemorialInvite" not found`

- [ ] **Step 3: Migration and model**

`php artisan make:migration create_memorial_invites_table --no-interaction`

```php
        Schema::create('memorial_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memorial_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->foreignId('used_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
```

(`down()`: `Schema::dropIfExists('memorial_invites');`)

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A link that lets one person ask to join a page's family. Its secret is never stored, only
 * a hash, so nobody who reads the database can use it.
 *
 * @property int $id
 * @property int $memorial_id
 * @property int $created_by
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property int|null $used_by
 * @property Carbon|null $used_at
 */
#[Unguarded]
class MemorialInvite extends Model
{
    public const DAYS = 14;

    /** Make an invitation; the returned secret goes in the link and is not kept. */
    public static function issue(Memorial $memorial, User $by): string
    {
        $token = Str::random(40);
        self::query()->create([
            'memorial_id' => $memorial->id,
            'created_by' => $by->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(self::DAYS),
        ]);

        return $token;
    }

    /** The invitation of this link, if it may still be used and its sender is still family. */
    public static function usable(string $token): ?self
    {
        $invite = self::query()->with(['memorial', 'creator'])
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')->where('expires_at', '>', now())->first();

        return $invite !== null && $invite->memorial->takesMembers() && $invite->memorial->isFamily($invite->creator) ? $invite : null;
    }

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }
}
```

- [ ] **Step 4: Write `app/Actions/JoinFamily.php`** (asking without a link, used in Task 5, is here too)

```php
<?php

namespace App\Actions;

use App\Enums\MemberStatus;
use App\Models\Memorial;
use App\Models\MemorialInvite;
use App\Models\MemorialMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Someone asks to join a page's family, with an invitation or by themselves. They only wait:
 * nothing opens until the inviter or the owner says yes.
 */
class JoinFamily
{
    public const WAITING = 'waiting';

    public const ALREADY = 'already';

    public const CLOSED = 'closed';

    public const TOO_MANY = 'too_many';

    public const TOO_SOON = 'too_soon';

    public function handle(Memorial $memorial, User $user, string $name, string $relation, ?MemorialInvite $invite = null): string
    {
        return DB::transaction(function () use ($memorial, $user, $name, $relation, $invite): string {
            // The page, then the account: two requests at once cannot pass a limit together.
            $memorial = Memorial::query()->lockForUpdate()->findOrFail($memorial->id);
            User::query()->lockForUpdate()->findOrFail($user->id);

            if (! $memorial->takesMembers()) {
                return self::CLOSED;
            }
            if ($memorial->isFamily($user)) {
                return self::ALREADY;
            }

            $row = $memorial->members()->where('user_id', $user->id)->first();

            if ($invite !== null) {
                $used = MemorialInvite::query()->whereKey($invite->id)->whereNull('used_at')->where('expires_at', '>', now())
                    ->update(['used_by' => $user->id, 'used_at' => now()]);
                if ($used === 0) {
                    return self::CLOSED;
                }
            } else {
                if ($row?->status === MemberStatus::Pending) {
                    return self::WAITING;
                }
                if ($row?->decided_at?->gt(now()->subDays(MemorialMember::ASK_AGAIN_DAYS))) {
                    return self::TOO_SOON;
                }
                if (MemorialMember::query()->pending()->where('user_id', $user->id)->whereNull('invited_by')->count() >= MemorialMember::MAX_WAITING) {
                    return self::TOO_MANY;
                }
            }

            $memorial->members()->updateOrCreate(['user_id' => $user->id], [
                'name' => $name,
                'relation' => $relation,
                'status' => MemberStatus::Pending,
                'invited_by' => $invite?->created_by,
                // Who said no before, if anyone: another member cannot undo that (waitsForOwner).
                'decided_by' => $row?->decided_by,
                'decided_at' => null,
            ]);
            if (blank($user->name)) {
                $user->update(['name' => $name]);
            }

            return self::WAITING;
        });
    }
}
```

- [ ] **Step 5: Policy**

```php
    /** See who is in the family. */
    public function seeFamily(User $user, Memorial $memorial): bool
    {
        return $memorial->isFamily($user) && ! $memorial->isOwnPageWhileAlive();
    }

    /** Send someone in the family a link to join. */
    public function invite(User $user, Memorial $memorial): bool
    {
        return $memorial->takesMembers() && $memorial->isFamily($user);
    }

    /** Remove a relative, or answer anyone who asks to join. */
    public function manageMembers(User $user, Memorial $memorial): bool
    {
        return $this->owns($user, $memorial) && $memorial->takesMembers();
    }

    /** Say yes or no to one person: the owner, or the relative who invited them. */
    public function confirmMember(User $user, Memorial $memorial, MemorialMember $member): bool
    {
        return $member->memorial_id === $memorial->id && $memorial->takesMembers()
            && ($this->owns($user, $memorial) || (! $member->waitsForOwner() && $member->invited_by === $user->id && $memorial->hasActiveMember($user)));
    }
```

with `use App\Models\MemorialMember;`. In `MemorialMember`:

```php
    /** Only the owner can let them in: they asked by themselves, or someone other than their inviter said no before. */
    public function waitsForOwner(): bool
    {
        return $this->invited_by === null || ($this->decided_by !== null && $this->decided_by !== $this->invited_by);
    }
```

- [ ] **Step 6: Controller and routes**

`app/Http/Controllers/JoinController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Actions\JoinFamily;
use App\Enums\MemberStatus;
use App\Models\Memorial;
use App\Models\MemorialInvite;
use App\Models\MemorialMember;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Joining a page's family. Plain form posts, so they work without a script on slow phones. */
class JoinController extends Controller
{
    /** Opened from WhatsApp, signed in or not: whose page it is and who invited them, nothing more. */
    public function invited(Request $request, string $token): Response
    {
        $invite = MemorialInvite::usable($token);
        if ($invite === null) {
            return $this->closed();
        }

        if ($request->user() === null) {
            $request->session()->put('url.intended', route('family.join', $token));
        }

        return response()->view('family.join', [
            'memorial' => $invite->memorial,
            'inviter' => $this->nameIn($invite->memorial, $invite->creator),
            'action' => route('family.join.store', $token),
            'key' => null,
        ]);
    }

    public function storeInvited(Request $request, string $token, JoinFamily $join): RedirectResponse|Response
    {
        $invite = MemorialInvite::usable($token);

        return $invite === null ? $this->closed() : $this->join($request, $invite->memorial, $join, $invite);
    }

    /** While they wait for a yes. */
    public function waiting(Request $request, MemorialMember $member): RedirectResponse|Response
    {
        abort_if($member->user_id !== $request->user()?->id || $member->status === MemberStatus::Declined, 404);

        if ($member->status === MemberStatus::Active) {
            return redirect()->route('memorials.show', $member->memorial);
        }

        return response()->view('family.join-waiting', [
            'memorial' => $member->memorial,
            'inviter' => $member->inviter !== null && ! $member->waitsForOwner() ? $this->nameIn($member->memorial, $member->inviter) : null,
        ]);
    }

    private function join(Request $request, Memorial $memorial, JoinFamily $join, ?MemorialInvite $invite): RedirectResponse|Response
    {
        $user = $request->user();
        abort_if($user === null, 403);

        // A relation written by hand wins over a chosen one.
        $written = $request->input('relation_other');
        if (is_string($written) && trim($written) !== '') {
            $request->merge(['relation' => $written]);
        }
        /** @var array{name: string, relation: string} $fields */
        $fields = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'relation' => ['required', 'string', 'max:40'],
        ], [
            'name.required' => __('family.join_name_required'),
            'relation.required' => __('family.join_relation_required'),
            '*.max' => __('family.join_long'),
        ]);

        return match ($join->handle($memorial, $user, trim($fields['name']), trim($fields['relation']), $invite)) {
            JoinFamily::ALREADY => redirect()->route('memorials.show', $memorial),
            JoinFamily::CLOSED => $this->closed(),
            JoinFamily::TOO_MANY => back()->withInput()->withErrors(['name' => __('family.join_too_many')]),
            JoinFamily::TOO_SOON => back()->withInput()->withErrors(['name' => __('family.join_too_soon')]),
            default => redirect()->route('family.waiting', $memorial->members()->where('user_id', $user->id)->firstOrFail()),
        };
    }

    /** Used, old, altered or never real: all look the same. */
    private function closed(): Response
    {
        return response()->view('family.join-closed', status: 404);
    }

    private function nameIn(Memorial $memorial, User $user): string
    {
        $name = $memorial->members()->active()->where('user_id', $user->id)->value('name') ?: $user->name;

        return filled($name) ? (string) $name : (string) __('family.someone');
    }
}
```

Routes. Public, beside `/m/{memorial}`:

```php
// An invitation to join a page's family, opened from WhatsApp.
Route::get('/join/{token}', [JoinController::class, 'invited'])->middleware('throttle:30,1')->name('family.join');
```

In the `auth` group:

```php
    Route::post('/join/{token}', [JoinController::class, 'storeInvited'])->middleware('throttle:10,1')->name('family.join.store');
    Route::get('/my/joining/{member}', [JoinController::class, 'waiting'])->name('family.waiting');
    Route::get('/m/{memorial}/members', [MemorialController::class, 'members'])->name('memorials.members');
```

`MemorialController`:

```php
    public function members(Memorial $memorial): View
    {
        abort_if(Gate::denies('seeFamily', $memorial), 404);

        return view('family.members', ['memorial' => $memorial]);
    }
```

`MemorialController::show`: add `'isFamily' => $memorial->isFamily($request->user()),` to the view data. In `memorial.blade.php`, directly after the `@endcan` of `@can('update', $memorial)`:

```blade
                @if ($isFamily && ! $memorial->isOwnPageWhileAlive())
                    <a href="{{ route('memorials.members', $memorial) }}"
                        class="inline-flex min-h-11 items-center gap-2 self-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage md:self-start">{{ __('family.members_link') }}</a>
                @endif
```

- [ ] **Step 7: Write `app/Livewire/FamilyManager.php`**

```php
<?php

namespace App\Livewire;

use App\Enums\MemberStatus;
use App\Models\Memorial;
use App\Models\MemorialInvite;
use App\Models\MemorialMember;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A page's family: who is in it, who would like to join, and inviting others. The owner sees
 * everyone waiting; a member only those they invited. Every action checks again on the server.
 */
class FamilyManager extends Component
{
    /** Links one person may make in an hour. */
    public const INVITES_PER_HOUR = 20;

    #[Locked]
    public int $memorialId;

    /** The link just made. Its secret is not stored, so it is shown only now. */
    #[Locked]
    public ?string $inviteUrl = null;

    public function mount(Memorial $memorial): void
    {
        Gate::authorize('seeFamily', $memorial);

        $this->memorialId = $memorial->id;
    }

    public function invite(): void
    {
        $memorial = $this->memorial();
        Gate::authorize('invite', $memorial);
        /** @var User $user */
        $user = Auth::user();

        if (! RateLimiter::attempt('family-invite:'.$user->id, self::INVITES_PER_HOUR, fn () => true, 3600)) {
            $this->addError('invite', __('family.invite_too_many'));

            return;
        }

        $this->inviteUrl = route('family.join', MemorialInvite::issue($memorial, $user));
    }

    public function closeInvite(): void
    {
        $this->inviteUrl = null;
    }

    public function confirm(int $id): void
    {
        $this->decide($id, MemberStatus::Active);
    }

    public function decline(int $id): void
    {
        $this->decide($id, MemberStatus::Declined);
    }

    public function render(): View
    {
        $memorial = $this->memorial();
        /** @var User $user */
        $user = Auth::user();
        $isOwner = $memorial->owner_id === $user->id;
        $active = $memorial->members()->active()->get();

        return view('livewire.family-manager', [
            'memorial' => $memorial,
            'user' => $user,
            'isOwner' => $isOwner,
            'owner' => $memorial->owner,
            'active' => $active,
            'pending' => ! $memorial->takesMembers() ? collect() : $memorial->members()->pending()->with(['user', 'inviter'])
                ->when(! $isOwner, fn ($query) => $query->where('invited_by', $user->id))->get()
                ->filter(fn (MemorialMember $member) => $isOwner || ! $member->waitsForOwner()),
            'names' => $active->mapWithKeys(fn (MemorialMember $member) => [$member->user_id => $member->label()]),
        ]);
    }

    private function decide(int $id, MemberStatus $status): void
    {
        $memorial = $this->memorial();
        $member = $memorial->members()->pending()->whereKey($id)->first();
        if ($member === null) {
            return;
        }
        Gate::authorize('confirmMember', [$memorial, $member]);

        $memorial->members()->pending()->whereKey($id)
            ->update(['status' => $status, 'decided_by' => Auth::id(), 'decided_at' => now()]);
    }

    /** The page, checked again on every call. */
    private function memorial(): Memorial
    {
        $memorial = Memorial::query()->findOrFail($this->memorialId);
        Gate::authorize('seeFamily', $memorial);

        return $memorial;
    }
}
```

- [ ] **Step 8: Write the views.** Match `design/family-members/01` to `04`.

`resources/views/family/members.blade.php`: as `family/hand-over.blade.php` in Task 3, in full:

```blade
<x-layouts.app :title="__('family.title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <livewire:family-manager :memorial="$memorial" />
        </div>
    </div>
</x-layouts.app>
```

`resources/views/livewire/family-manager.blade.php`

```blade
@php
    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $outline = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid px-6 text-center text-ui font-medium text-sage hover:bg-sage-tint';
    $quiet = 'inline-flex min-h-11 cursor-pointer items-center text-ui text-muted underline underline-offset-4 hover:text-ink';
    $h2 = 'font-serif text-xl font-medium text-ink';
@endphp
<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-1 text-center">
        <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __($inviteUrl ? 'family.invite' : 'family.title') }}</h1>
        <p class="leading-[1.7]">{{ $memorial->name }} <x-life-years :memorial="$memorial" class="before:content-['·_']" /></p>
    </div>

    @if ($inviteUrl)
        @php($text = __('family.invite_message', ['name' => $memorial->name]))
        <div class="glass sheet flex flex-col gap-4">
            <p class="text-label font-medium text-ink">{{ __('family.invite_preview') }}</p>
            <p class="rounded-card bg-sage-tint p-4 leading-[1.7] break-words">{{ $text }}<br><span class="text-sage">{{ $inviteUrl }}</span></p>
            <a href="https://wa.me/?text={{ rawurlencode($text.' '.$inviteUrl) }}" target="_blank" rel="noopener noreferrer" class="{{ $main }}">{{ __('family.invite_send') }}</a>
            <button type="button" x-data="{ copied: false }" x-on:click="navigator.clipboard.writeText({{ Js::from($inviteUrl) }}).then(() => copied = true)" class="{{ $outline }}">
                <span x-show="!copied">{{ __('family.invite_copy') }}</span><span x-show="copied" x-cloak role="status">{{ __('family.invite_copied') }}</span>
            </button>
        </div>
        <div class="glass sheet">
            <ul class="flex list-disc flex-col gap-2 pl-5 leading-[1.7]">
                @foreach (__('family.invite_facts') as $fact)
                    <li>{{ $fact }}</li>
                @endforeach
            </ul>
        </div>
        <button type="button" wire:click="closeInvite" class="{{ $quiet }} self-center">{{ __('family.back') }}</button>
    @else
        @if ($pending->isNotEmpty())
            <section class="glass sheet flex flex-col gap-4" aria-labelledby="waiting-heading">
                <h2 id="waiting-heading" class="{{ $h2 }}">{{ __('family.waiting_heading') }}</h2>
                <ul class="flex flex-col gap-5">
                    @foreach ($pending as $person)
                        <li wire:key="pending-{{ $person->id }}" class="flex flex-col gap-2">
                            <span class="font-serif text-lg font-medium text-ink">{{ $person->label() }}</span>
                            <span class="text-meta text-muted">{{ $person->relation }}@if ($person->user->phone) · @digits(__('family.phone_ends', ['digits' => substr($person->user->phone, -3)]))@endif</span>
                            <p class="leading-[1.7]">{{ $person->inviter ? __('family.invited_by', ['name' => $names[$person->invited_by] ?? ($person->inviter->name ?: __('family.someone'))]) : __('family.asked') }}</p>
                            <div class="grid grid-cols-2 gap-2.5">
                                <button type="button" wire:click="confirm({{ $person->id }})" class="{{ $main }}">{{ __('family.yes_them') }}</button>
                                <button type="button" wire:click="decline({{ $person->id }})" class="{{ $outline }}">{{ __('family.no') }}</button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="glass sheet flex flex-col gap-2" aria-labelledby="members-heading">
            <h2 id="members-heading" class="{{ $h2 }}">{{ __('family.members_heading') }}</h2>
            <ul class="flex flex-col divide-y divide-line">
                @if ($owner)
                    <li class="flex min-h-16 items-center justify-between gap-4 py-2">
                        <span class="flex flex-col">
                            <span class="font-serif text-lg font-medium text-ink">{{ $owner->name ?: __('family.someone') }}</span>
                            <span class="text-meta text-muted">{{ __('family.looks_after') }}</span>
                        </span>
                        @if ($isOwner)<span class="rounded-full bg-sage-tint px-3 py-0.5 text-label font-medium text-ink">{{ __('family.you') }}</span>@endif
                    </li>
                @endif
                @foreach ($active as $member)
                    <li wire:key="member-{{ $member->id }}" class="flex min-h-16 items-center justify-between gap-4 py-2">
                        <span class="flex flex-col">
                            <span class="font-serif text-lg font-medium text-ink">{{ $member->label() }}</span>
                            <span class="text-meta text-muted">{{ $member->relation }}</span>
                        </span>
                        @if ($member->user_id === $user->id)
                            <span class="rounded-full bg-sage-tint px-3 py-0.5 text-label font-medium text-ink">{{ __('family.you') }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>

        @can('invite', $memorial)
            <button type="button" wire:click="invite" class="{{ $main }}">{{ __('family.invite') }}</button>
            @error('invite') <p role="alert" class="text-meta text-gold">{{ $message }}</p> @enderror
        @endcan
        @can('transfer', $memorial)
            <a href="{{ route('memorials.hand-over', $memorial) }}" class="{{ $outline }}">{{ __('family.hand_title') }}</a>
        @endcan
        <a href="{{ route('memorials.show', $memorial) }}" class="{{ $quiet }} self-center">{{ __('family.back') }}</a>
    @endif
</div>
```

`resources/views/family/join.blade.php`

```blade
@php
    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
@endphp
{{-- The title is what WhatsApp shows as a preview, so it names nobody. --}}
<x-layouts.app :title="__('family.join_title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[25px] leading-normal font-medium text-ink md:text-4xl">{{ $inviter ? __('family.join_invited', ['name' => $inviter]) : __('family.join_title') }}</h1>
                <p class="leading-[1.7]">{{ __('family.join_page', ['name' => $memorial->name]) }} <x-life-years :memorial="$memorial" class="before:content-['·_']" /></p>
            </div>

            <div class="glass sheet flex flex-col gap-5">
                @guest
                    <p class="leading-[1.7]">{{ __('family.join_privacy') }}</p>
                    <a href="{{ route('login') }}" class="{{ $main }}">{{ __('family.join_sign_in') }}</a>
                @else
                    <form method="POST" action="{{ $action }}" class="flex flex-col gap-5" novalidate>
                        @csrf
                        @if ($key)<input type="hidden" name="key" value="{{ $key }}">@endif
                        <div class="flex flex-col gap-2">
                            <label for="join-name" class="{{ $label }}">{{ __('family.join_name') }}</label>
                            <input id="join-name" name="name" type="text" maxlength="80" autocomplete="name" value="{{ old('name', auth()->user()?->name) }}" class="{{ $field }}"
                                @error('name') aria-invalid="true" aria-describedby="join-name-error" @enderror>
                            @error('name') <p id="join-name-error" class="{{ $error }}">@digits($message)</p> @enderror
                        </div>
                        <fieldset class="flex min-w-0 flex-col gap-2">
                            <legend class="{{ $label }} mb-2">{{ __('family.join_relation', ['name' => $memorial->name]) }}</legend>
                            <div class="grid grid-cols-3 gap-2">
                                @foreach (__('family.relations') as $relation)
                                    <label class="flex min-h-12 cursor-pointer items-center justify-center rounded-full border border-field bg-surface-raised px-2 text-ui text-ink has-checked:border-sage has-checked:bg-sage has-checked:text-surface-raised has-focus-visible:outline-2 has-focus-visible:outline-gold">
                                        <input type="radio" name="relation" value="{{ $relation }}" class="sr-only" @checked(old('relation') === $relation)>{{ $relation }}
                                    </label>
                                @endforeach
                            </div>
                            <label for="join-other" class="text-meta text-muted">{{ __('family.relation_other') }}</label>
                            <input id="join-other" name="relation_other" type="text" maxlength="40" value="{{ old('relation_other') }}" class="{{ $field }}">
                            @error('relation') <p role="alert" class="{{ $error }}">{{ $message }}</p> @enderror
                        </fieldset>
                        <p class="rounded-card bg-sage-tint p-4 text-meta leading-[1.7]">{{ __('family.join_privacy') }}</p>
                        <button type="submit" class="{{ $main }}">{{ __('family.join_send') }}</button>
                    </form>
                @endguest
            </div>
        </div>
    </div>
</x-layouts.app>
```

`resources/views/family/join-closed.blade.php`

```blade
<x-layouts.app :title="__('family.join_closed_title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-4 text-center">
            <h1 class="font-serif text-[25px] leading-normal font-medium text-ink md:text-4xl">{{ __('family.join_closed_title') }}</h1>
            <p class="leading-[1.7]">@digits(__('family.join_closed'))</p>
        </div>
    </div>
</x-layouts.app>
```

`resources/views/family/join-waiting.blade.php`

```blade
<x-layouts.app :title="__('family.wait_title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[25px] leading-normal font-medium text-ink md:text-4xl">{{ __('family.wait_title') }}</h1>
                <p class="leading-[1.7]">{{ $inviter ? __('family.wait_invited', ['name' => $inviter]) : __('family.wait_asked') }}</p>
            </div>
            @if ($inviter)
                <div class="glass sheet flex flex-col gap-4">
                    <p class="leading-[1.7]">{{ __('family.wait_no_sms') }}</p>
                    <a href="https://wa.me/?text={{ rawurlencode(__('family.wait_message', ['name' => $memorial->name])) }}" target="_blank" rel="noopener noreferrer"
                        class="inline-flex min-h-13 w-full items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised">{{ __('family.wait_tell') }}</a>
                </div>
            @endif
            <a href="{{ route('my.memorials') }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('editor.mine') }}</a>
        </div>
    </div>
</x-layouts.app>
```

- [ ] **Step 9: Run the tests**

Run: `php artisan test --compact tests/Feature/JoinByInviteTest.php`
Expected: PASS

- [ ] **Step 10: Check and commit**

```bash
npm run build && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse && php artisan test --compact
git add -A && git commit -m "feat: invite relatives to a page with a one-time link"
```

---

### Task 5: Asking to join, leaving and removing

**Files:**
- Create: `app/Actions/LeaveFamily.php`
- Modify: `JoinController.php`, `FamilyManager.php`, `family-manager.blade.php`, `MemorialController.php`, `memorial.blade.php`, `routes/web.php`
- Test: `tests/Feature/FamilyRequestTest.php`

**Interfaces:**
- Consumes: `JoinFamily::handle()`, `Memorial::takesMembers()`.
- Produces: `LeaveFamily::handle(MemorialMember $member, bool $takeAway, ?User $removedBy = null): void`; `FamilyManager::remove(int $id)`, `leave(bool $takeAway)`; routes `memorials.join`, `memorials.join.store`; view variable `$isFamily` on `memorial.blade.php`.

- [ ] **Step 1: Write the failing test** `tests/Feature/FamilyRequestTest.php`

```php
<?php

use App\Enums\MemberStatus;
use App\Enums\TransferStatus;
use App\Livewire\FamilyManager;
use App\Models\Media;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\MemorialTransfer;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

function askToJoin(Memorial $page): void
{
    post(route('memorials.join.store', $page), ['name' => 'রিনা', 'relation' => 'বোন', 'key' => $page->link_token]);
}

it('offers joining on a public page, and only the owner sees the request', function () {
    $page = familyPage(['visibility' => 'public']);
    $asker = User::factory()->create();
    actingAs($asker);

    get(route('memorials.show', $page))->assertSee(__('family.join_ask'));
    askToJoin($page);

    $row = MemorialMember::sole();
    expect($row->status)->toBe(MemberStatus::Pending)->and($row->invited_by)->toBeNull()->and($page->isFamily($asker))->toBeFalse();

    actingAs(memberOf($page));
    Livewire::test(FamilyManager::class, ['memorial' => $page])->assertDontSee('রিনা')->call('confirm', $row->id)->assertForbidden();
    actingAs($page->owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->assertSee('রিনা')->call('confirm', $row->id);
    expect($row->fresh()?->status)->toBe(MemberStatus::Active);
});

it('needs the key on a link-only page and hides a family-only page', function () {
    $link = familyPage(['visibility' => 'link']);
    actingAs(User::factory()->create());

    get(route('memorials.join', $link))->assertNotFound();
    get(route('memorials.join', [$link, 'key' => $link->link_token]))->assertOk();
    get(route('memorials.join', familyPage()))->assertNotFound();
    askToJoin(familyPage());
    expect(MemorialMember::query()->count())->toBe(0);
});

it('does not offer joining on a page that takes no members', function () {
    $page = Memorial::factory()->create();
    actingAs(User::factory()->create());

    get(route('memorials.show', $page))->assertDontSee(__('family.join_ask'));
    get(route('memorials.join', $page))->assertNotFound();
});

it('lets five requests wait and no more', function () {
    actingAs(User::factory()->create());
    foreach (range(1, 6) as $i) {
        askToJoin(familyPage(['visibility' => 'public']));
    }

    expect(MemorialMember::query()->pending()->count())->toBe(5);
});

it('lets a declined person ask again after 30 days', function () {
    $page = familyPage(['visibility' => 'public']);
    $user = memberOf($page, ['status' => MemberStatus::Declined, 'decided_at' => now()]);
    actingAs($user);

    askToJoin($page);
    expect(MemorialMember::sole()->status)->toBe(MemberStatus::Declined);
    travel(31)->days();
    askToJoin($page);
    expect(MemorialMember::sole()->status)->toBe(MemberStatus::Pending);
});

it('lets the owner remove a member, whose photos stay and whose access ends at once', function () {
    $page = familyPage();
    $member = memberOf($page);
    $photo = Media::factory()->for($page)->create(['uploaded_by' => $member->id]);
    $offer = MemorialTransfer::factory()->for($page)->create(['from_user_id' => $page->owner_id, 'to_user_id' => $member->id]);

    actingAs($page->owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('remove', MemorialMember::sole()->id);

    expect($photo->fresh())->not->toBeNull()->and($offer->fresh()?->status)->toBe(TransferStatus::Cancelled);
    actingAs($member);
    get(route('memorials.show', $page))->assertNotFound();
});

it('ends an offer made to the phone number of someone removed', function () {
    $page = familyPage();
    $member = memberOf($page);
    $offer = MemorialTransfer::factory()->for($page)->create(['from_user_id' => $page->owner_id, 'to_user_id' => null, 'to_phone' => $member->phone]);

    actingAs($page->owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('remove', MemorialMember::sole()->id);

    expect($offer->fresh()?->status)->toBe(TransferStatus::Cancelled)->and($offer->fresh()?->to_phone)->toBeNull();
});

it('makes someone who was removed wait before asking again', function () {
    $page = familyPage(['visibility' => 'public']);
    $member = memberOf($page);
    actingAs($page->owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('remove', MemorialMember::sole()->id);

    actingAs($member);
    askToJoin($page);
    expect(MemorialMember::sole()->status)->toBe(MemberStatus::Declined);
});

it('shows someone who already asked that they are waiting', function () {
    $page = familyPage(['visibility' => 'public']);
    actingAs(User::factory()->create());
    askToJoin($page);

    get(route('memorials.join', $page))->assertRedirect(route('family.waiting', MemorialMember::sole()));
});

it('sends a guest to sign in before asking', function () {
    get(route('memorials.join', familyPage(['visibility' => 'public'])))->assertRedirect(route('login'));
});

it('does not let a member remove another', function () {
    $page = familyPage();
    memberOf($page);
    $other = MemorialMember::sole();
    actingAs(memberOf($page));

    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('remove', $other->id)->assertForbidden();
    expect($other->fresh()?->status)->toBe(MemberStatus::Active);
});

it('lets a member leave, keeping or taking what they added', function (bool $takeAway) {
    $page = familyPage();
    $member = memberOf($page);
    $theirs = Media::factory()->for($page)->create(['uploaded_by' => $member->id]);
    $other = Media::factory()->for($page)->create(['uploaded_by' => $page->owner_id]);
    actingAs($member);

    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('leave', $takeAway)->assertRedirect(route('my.memorials'));

    expect($theirs->fresh() === null)->toBe($takeAway)->and($other->fresh())->not->toBeNull()
        ->and(MemorialMember::query()->count())->toBe(0);
    get(route('memorials.show', $page))->assertNotFound();
})->with([true, false]);
```

- [ ] **Step 2: Run it**

Run: `php artisan test --compact tests/Feature/FamilyRequestTest.php`
Expected: FAIL, `Route [memorials.join] not defined`

- [ ] **Step 3: Write `app/Actions/LeaveFamily.php`**

```php
<?php

namespace App\Actions;

use App\Enums\MemberStatus;
use App\Enums\TransferStatus;
use App\Models\Media;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Someone stops being family: they leave, or the owner removes them. Access ends first, then
 * what they added is deleted if they asked for that. A removed person's row stays as declined,
 * so they cannot ask again at once.
 */
class LeaveFamily
{
    public function handle(MemorialMember $member, bool $takeAway, ?User $removedBy = null): void
    {
        $memorial = $member->memorial;

        $gone = DB::transaction(function () use ($member, $memorial, $removedBy): bool {
            // The page first, as when an offer is accepted: whoever became its owner meanwhile stays.
            Memorial::query()->lockForUpdate()->findOrFail($memorial->id);
            $member = $memorial->members()->active()->with('user')->find($member->id);
            if ($member === null) {
                return false;
            }

            // Also an offer made to their number: they must not take the page over afterwards.
            $phone = $member->user->phone;
            $memorial->transfers()->where('status', TransferStatus::Pending)
                ->where(fn (Builder $query) => $query->where('to_user_id', $member->user_id)
                    ->when($phone !== null, fn (Builder $query) => $query->orWhere('to_phone', $phone)))
                ->update(['status' => TransferStatus::Cancelled, 'to_phone' => null, 'decided_at' => now()]);

            $removedBy === null ? $member->delete() : $member->update([
                'status' => MemberStatus::Declined,
                'decided_by' => $removedBy->id,
                'decided_at' => now(),
            ]);

            return true;
        });

        if ($gone && $takeAway) {
            // One by one, so each file goes with its row.
            $memorial->media()->where('uploaded_by', $member->user_id)->get()->each(fn (Media $media) => $media->delete());
        }
    }
}
```

- [ ] **Step 4: Asking.** In `JoinController`, with `use Illuminate\Support\Facades\Gate;`:

```php
    /** Someone who may open the page says they are in the family. */
    public function ask(Request $request, Memorial $memorial): Response|RedirectResponse
    {
        $key = $this->authorizeAsking($request, $memorial);

        $waiting = $memorial->members()->pending()->where('user_id', $request->user()?->id)->first();
        if ($waiting !== null) {
            return redirect()->route('family.waiting', $waiting);
        }

        return $memorial->isFamily($request->user())
            ? redirect()->route('memorials.show', $memorial)
            : response()->view('family.join', ['memorial' => $memorial, 'inviter' => null, 'action' => route('memorials.join.store', $memorial), 'key' => $key]);
    }

    public function storeAsk(Request $request, Memorial $memorial, JoinFamily $join): RedirectResponse|Response
    {
        $this->authorizeAsking($request, $memorial);

        return $this->join($request, $memorial, $join, null);
    }

    /** Only on a page they may already open; any other does not exist. Returns the link's key. */
    private function authorizeAsking(Request $request, Memorial $memorial): ?string
    {
        $key = $request->input('key');
        $key = is_string($key) ? $key : null;
        abort_if(! $memorial->takesMembers() || Gate::denies('view', [$memorial, $key]), 404);

        return $key;
    }
```

Routes in the `auth` group (a guest is sent to sign in and back):

```php
    Route::get('/m/{memorial}/join', [JoinController::class, 'ask'])->name('memorials.join');
    Route::post('/m/{memorial}/join', [JoinController::class, 'storeAsk'])->middleware('throttle:10,1')->name('memorials.join.store');
```

In `memorial.blade.php`, before the `@endif` that closes the family link (Task 4):

```blade
                @elseif (! $isFamily && $memorial->takesMembers())
                    <a href="{{ route('memorials.join', $memorial->visibility === Visibility::Link ? [$memorial, 'key' => $memorial->link_token] : $memorial) }}" rel="nofollow"
                        class="inline-flex min-h-11 items-center gap-2 self-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage md:self-start">{{ __('family.join_ask') }}</a>
                @endif
```

- [ ] **Step 5: Removing and leaving.** In `FamilyManager`:

```php
    /** The owner removes a member; their photos and story stay. */
    public function remove(int $id, LeaveFamily $leave): void
    {
        $memorial = $this->memorial();
        Gate::authorize('manageMembers', $memorial);

        $member = $memorial->members()->active()->whereKey($id)->first();
        if ($member !== null) {
            $leave->handle($member, takeAway: false, removedBy: Auth::user());
        }
    }

    public function leave(bool $takeAway, LeaveFamily $leave): void
    {
        $member = $this->memorial()->members()->active()->where('user_id', Auth::id())->first();
        if ($member === null) {
            return;
        }

        $leave->handle($member, $takeAway);
        session()->flash('status', __('family.left'));
        $this->redirectRoute('my.memorials');
    }
```

with `use App\Actions\LeaveFamily;`. In `family-manager.blade.php`, replace the member row's `@endif` after the "you" label with:

```blade
                        @elseif ($isOwner)
                            <button type="button" wire:click="remove({{ $member->id }})" wire:confirm="{{ __('family.remove_confirm') }}" class="{{ $quiet }} shrink-0">{{ __('family.remove') }}<span class="sr-only"> {{ $member->label() }}</span></button>
                        @endif
```

add to `lang/bn/family.php` and `lang/en/family.php` after `leave_take`:

```php
    'leave_take_confirm' => 'আপনার দেওয়া সব ছবি ও স্মৃতি মুছে যাবে, আর আপনি পরিবার থেকে বেরিয়ে যাবেন। এগুলো আর ফেরত আনা যাবে না।',
    'leave_take_confirm' => 'All your photos and your story will be deleted and you will leave the family. They cannot be brought back.',
```

and before the last "back" link:

```blade
        @unless ($isOwner)
            <details class="flex flex-col text-center">
                <summary class="{{ $quiet }} justify-center">{{ __('family.leave') }}</summary>
                <div class="glass sheet mt-3 flex flex-col gap-3">
                    <p class="leading-[1.7]">{{ __('family.leave_question') }}</p>
                    <button type="button" wire:click="leave(false)" class="{{ $outline }}">{{ __('family.leave_keep') }}</button>
                    <button type="button" wire:click="leave(true)" wire:confirm="{{ __('family.leave_take_confirm') }}" class="{{ $outline }}">{{ __('family.leave_take') }}</button>
                </div>
            </details>
        @endunless
```

- [ ] **Step 6: Run the tests**

Run: `php artisan test --compact tests/Feature/FamilyRequestTest.php tests/Feature/JoinByInviteTest.php tests/Feature/MemorialPageTest.php`
Expected: PASS

- [ ] **Step 7: Check and commit**

```bash
npm run build && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse && php artisan test --compact
git add -A && git commit -m "feat: ask to join a family page, leave it, remove a member"
```

---

### Task 6: Members add photos and videos

**Files:**
- Create: `app/Enums/Audience.php`, a migration, `resources/views/family/add.blade.php`
- Modify: `app/Models/{Media,Memorial}.php`, `app/Jobs/RenameMemorialMedia.php`, `app/Livewire/MediaManager.php`, `media-manager.blade.php`, `MemorialPolicy.php`, `MemorialController.php`, `memorial.blade.php`, `app/Console/Commands/FetchNotablePhotos.php`, `database/factories/MediaFactory.php`, `routes/web.php`
- Test: `tests/Feature/SharedMediaTest.php`

**Interfaces:**
- Produces: `Audience::{Waiting,Family,Everyone}`; `Media::scopeVisibleTo(Builder $query, ?User $user, Memorial $memorial)`; `Media::uploader(): BelongsTo`; `Memorial::familyNames(): array<int, string>`; policy ability `contribute`; `MediaManager::setAudience(int $id, string $audience)`; `new RenameMemorialMedia(int $memorialId, ?int $mediaId = null)`; route `memorials.add`.

- [ ] **Step 1: Write the failing test** `tests/Feature/SharedMediaTest.php`

```php
<?php

use App\Enums\Audience;
use App\Livewire\MediaManager;
use App\Models\Media;
use App\Models\Memorial;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    foreach (['local', 'public'] as $name) {
        Storage::fake($name)->buildTemporaryUploadUrlsUsing(fn (string $path): array => ['url' => 'https://upload.test/'.$path, 'headers' => []]);
    }
});

/** A ready photo with files, for this audience. */
function sharedPhoto(Memorial $page, Audience $audience, ?User $by = null): Media
{
    $photo = Media::factory()->for($page)->create(['audience' => $audience, 'uploaded_by' => $by?->id]);
    Storage::disk('public')->put((string) $photo->path, 'file');
    Storage::disk('public')->put((string) $photo->thumb_path, 'thumb');

    return $photo;
}

it('treats a photo as waiting unless something says otherwise', function () {
    $page = familyPage();
    DB::table('media')->insert(['memorial_id' => $page->id, 'kind' => 'photo', 'status' => 'ready', 'disk' => 'local']);

    expect(Media::sole()->audience)->toBe(Audience::Waiting);
});

it('shows a member\'s photo to the family at once and to nobody else', function (Audience $audience) {
    $page = familyPage(['visibility' => 'public']);
    $member = memberOf($page, ['name' => 'ইমরান চৌধুরী']);
    $photo = sharedPhoto($page, $audience, $member);

    foreach ([route('memorials.show', $page), route('memorials.card', $page), route('home')] as $url) {
        get($url)->assertOk()->assertDontSee((string) $photo->thumb_path)->assertDontSee((string) $photo->path)->assertDontSee('ইমরান চৌধুরী');
    }
    expect($page->fresh()?->portrait)->toBeNull();

    actingAs(User::factory()->create(['is_admin' => true]));
    get(route('memorials.show', $page))->assertDontSee((string) $photo->thumb_path);

    actingAs($page->owner);
    get(route('memorials.show', $page))->assertSee((string) $photo->thumb_path)->assertSee('ইমরান চৌধুরী')->assertSee(__('family.family_only'));
})->with([Audience::Waiting, Audience::Family]);

it('never names who added a photo to the public', function () {
    $page = familyPage(['visibility' => 'public']);
    $photo = sharedPhoto($page, Audience::Everyone, memberOf($page, ['name' => 'ইমরান চৌধুরী']));

    get(route('memorials.show', $page))->assertSee((string) $photo->thumb_path)
        ->assertDontSee('ইমরান চৌধুরী')->assertDontSee((string) $photo->uploader?->name);
});

it('uses the first photo everyone may see as the portrait', function () {
    $page = familyPage(['visibility' => 'public']);
    sharedPhoto($page, Audience::Family);
    $shown = sharedPhoto($page, Audience::Everyone);

    expect($page->portrait?->id)->toBe($shown->id);
    actingAs($page->owner);
    expect(get(route('memorials.show', $page))->viewData('portrait')->id)->toBe($shown->id);
});

it('makes a member\'s upload wait and the owner\'s public', function () {
    $page = familyPage();
    actingAs(memberOf($page));
    Livewire::test(MediaManager::class, ['memorial' => $page])->call('start', 'photo', 300_000, 'image/jpeg');
    actingAs($page->owner);
    Livewire::test(MediaManager::class, ['memorial' => $page])->call('start', 'photo', 300_000, 'image/jpeg');

    expect(Media::query()->oldest('id')->pluck('audience')->all())->toBe([Audience::Waiting, Audience::Everyone]);
});

it('lets a member touch only their own photos', function () {
    $page = familyPage();
    $member = memberOf($page);
    $mine = sharedPhoto($page, Audience::Waiting, $member);
    $other = sharedPhoto($page, Audience::Everyone, $page->owner);
    actingAs($member);

    Livewire::test(MediaManager::class, ['memorial' => $page])
        ->assertSee((string) $mine->thumb_path)->assertDontSee((string) $other->thumb_path)
        ->call('remove', $other->id)->set("captions.{$other->id}", 'বদলানো')->call('saveCaption', $other->id)
        ->call('remove', $mine->id);

    expect($other->fresh()?->caption)->toBeNull()->and($mine->fresh())->toBeNull();
});

it('does not let a member decide who sees a photo', function () {
    $page = familyPage();
    $member = memberOf($page);
    $mine = sharedPhoto($page, Audience::Waiting, $member);
    actingAs($member);

    Livewire::test(MediaManager::class, ['memorial' => $page])->call('setAudience', $mine->id, 'everyone')->assertForbidden();
    expect($mine->fresh()?->audience)->toBe(Audience::Waiting);
});

it('has no family-only photos on a living person\'s own page', function () {
    $user = User::factory()->create();
    $page = Memorial::factory()->living()->create(['owner_id' => $user->id, 'subject_user_id' => $user->id]);
    $photo = sharedPhoto($page, Audience::Everyone, $page->owner);
    actingAs($page->owner);

    Livewire::test(MediaManager::class, ['memorial' => $page])->assertDontSee(__('family.approve_family'))
        ->call('setAudience', $photo->id, 'family')->assertForbidden();
    expect($photo->fresh()?->audience)->toBe(Audience::Everyone);
});

it('sends an approved photo back for approval when its adder changes the caption', function () {
    $page = familyPage();
    $member = memberOf($page);
    $mine = sharedPhoto($page, Audience::Everyone, $member);
    actingAs($member);

    Livewire::test(MediaManager::class, ['memorial' => $page])->call('saveCaption', $mine->id);
    expect($mine->fresh()?->audience)->toBe(Audience::Everyone);
    Livewire::test(MediaManager::class, ['memorial' => $page])->set("captions.{$mine->id}", 'নতুন লেখা')->call('saveCaption', $mine->id);
    expect($mine->fresh()?->audience)->toBe(Audience::Waiting);
});

it('renames the files when a photo goes back to the family', function () {
    $page = familyPage(['visibility' => 'public']);
    $photo = sharedPhoto($page, Audience::Everyone);
    $other = sharedPhoto($page, Audience::Everyone);
    $old = (string) $photo->path;
    actingAs($page->owner);

    Livewire::test(MediaManager::class, ['memorial' => $page])->call('setAudience', $photo->id, 'family')->assertHasNoErrors();

    $photo->refresh();
    expect($photo->audience)->toBe(Audience::Family)->and($photo->path)->not->toBe($old)
        ->and($other->fresh()?->path)->toBe($other->path);
    Storage::disk('public')->assertMissing($old)->assertExists((string) $photo->path);
});

it('ends uploading when someone is no longer a member, and on a page without an owner', function () {
    $page = familyPage();
    $member = memberOf($page);
    actingAs($member);
    $open = Livewire::test(MediaManager::class, ['memorial' => $page]);
    $page->members()->delete();
    $open->call('start', 'photo', 300_000, 'image/jpeg')->assertForbidden();
    get(route('memorials.add', $page))->assertNotFound();

    $orphan = familyPage();
    actingAs(memberOf($orphan));
    get(route('memorials.add', $orphan))->assertOk();
    $open = Livewire::test(MediaManager::class, ['memorial' => $orphan]);
    $orphan->owner?->delete();
    get(route('memorials.add', $orphan))->assertNotFound();
    $open->call('start', 'photo', 300_000, 'image/jpeg')->assertForbidden();
});

it('does not show an admin the family\'s own photos on a page left without an owner', function () {
    $page = familyPage();
    $hidden = sharedPhoto($page, Audience::Family);
    $page->owner?->delete();
    actingAs(User::factory()->create(['is_admin' => true]));

    get(route('admin.memorials.edit', $page))->assertOk()->assertDontSee((string) $hidden->thumb_path);
});
```

- [ ] **Step 2: Run it**

Run: `php artisan test --compact tests/Feature/SharedMediaTest.php`
Expected: FAIL, `Class "App\Enums\Audience" not found`

- [ ] **Step 3: Enum and migration**

```php
<?php

namespace App\Enums;

/** Who sees a photo, video or story: the family while it waits, the family by choice, or whoever may open the page. */
enum Audience: string
{
    case Waiting = 'waiting';
    case Family = 'family';
    case Everyone = 'everyone';
}
```

`php artisan make:migration add_audience_to_media_table --no-interaction`

```php
    /**
     * Everything already on a page stays visible to everyone. From now on a row that does not
     * say is waiting, so a mistake hides a photo instead of showing it.
     */
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->string('audience', 10)->default('everyone')->after('status');
        });
        Schema::table('media', function (Blueprint $table) {
            $table->string('audience', 10)->default('waiting')->change();
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn('audience');
        });
    }
```

Add `'audience' => Audience::Everyone,` to `MediaFactory::definition()` and to the `create([...])` in `FetchNotablePhotos`.

- [ ] **Step 4: Models and job**

`Media`: `@property Audience $audience` and `@property-read User|null $uploader` in the docblock, `'audience' => Audience::class` in `casts()`, and:

```php
        // No longer for everyone: a link someone saved must stop working.
        static::updated(function (Media $media): void {
            if ($media->path !== null && $media->getOriginal('audience') === Audience::Everyone && $media->audience !== Audience::Everyone) {
                RenameMemorialMedia::dispatch($media->memorial_id, $media->id);
            }
        });
```

in `booted()`, and:

```php
    /**
     * What this person may see on this page: everything for its family, else only what is for
     * everyone. The page itself is checked first, by MemorialPolicy::view.
     *
     * @param  Builder<Media>  $query
     * @return Builder<Media>
     */
    public function scopeVisibleTo(Builder $query, ?User $user, Memorial $memorial): Builder
    {
        return $memorial->isFamily($user) ? $query : $query->where('audience', Audience::Everyone);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
```

`Memorial::portrait()`: add `->where('audience', Audience::Everyone)` to its closure. Also:

```php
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
```

`RenameMemorialMedia`: constructor `public function __construct(public int $memorialId, public ?int $mediaId = null) {}`, and at the start of `handle()`:

```php
        if ($this->mediaId !== null) {
            $media = Media::query()->find($this->mediaId);
            // For everyone again before this ran: the old name may stay.
            if ($media !== null && $media->path !== null && $media->audience !== Audience::Everyone) {
                $this->rename($media);
            }

            return;
        }
```

- [ ] **Step 5: Policy and `MediaManager`**

```php
    /** Add photos, videos and a story: whoever manages them, and members of a page with an owner. */
    public function contribute(User $user, Memorial $memorial): bool
    {
        return $this->manageMedia($user, $memorial) || ($memorial->takesMembers() && $memorial->hasActiveMember($user));
    }
```

In `MediaManager`: replace `manageMedia` with `contribute` in `mount()` and `memorial()`. In `mount()`, set `$this->captions = $this->editable($memorial)->pluck('caption', 'id')->…`. In `start()`'s `create([...])` add `'audience' => Gate::allows('manageMedia', $memorial) ? Audience::Everyone : Audience::Waiting,`. In `render()` use `$this->editable($memorial)->where('status', '!=', MediaStatus::Uploading)->get()` and pass `'shared' => $memorial->takesMembers(), 'manages' => $this->decides($memorial),`. Change `ownMedia()` to `return $this->editable($this->memorial())->whereKey($id)->first();`. In `saveCaption()` replace the last two lines with:

```php
        $caption = trim((string) ($this->captions[$id] ?? ''));
        $caption = $caption === '' ? null : $caption;
        if ($caption === $media->caption) {
            return;
        }

        // New words from a member have not been seen by the owner yet.
        $waits = $media->audience === Audience::Everyone && Gate::denies('manageMedia', $this->memorial());
        $media->update(['caption' => $caption] + ($waits ? ['audience' => Audience::Waiting] : []));
```

and add:

```php
    /** Everyone or only the family: for whoever manages the page's photos. */
    public function setAudience(int $id, string $audience): void
    {
        abort_unless($this->decides($this->memorial()), 403);

        $audience = Audience::tryFrom($audience);
        if ($audience === Audience::Everyone || $audience === Audience::Family) {
            $this->ownMedia($id)?->update(['audience' => $audience]);
        }
    }

    /** Only a page that relatives can join has photos for the family alone. */
    private function decides(Memorial $memorial): bool
    {
        return $memorial->takesMembers() && Gate::allows('manageMedia', $memorial);
    }

    /**
     * What this person may change here: the owner everything, a member what they added, an admin
     * (on a page with no owner) only what everyone sees anyway.
     *
     * @return HasMany<Media, Memorial>
     */
    private function editable(Memorial $memorial): HasMany
    {
        return match (true) {
            Gate::denies('manageMedia', $memorial) => $memorial->media()->where('uploaded_by', Auth::id()),
            $memorial->owner_id === null => $memorial->media()->where('audience', Audience::Everyone),
            default => $memorial->media(),
        };
    }
```

The page limits in `start()` keep counting all of `$memorial->media()`: they are shared by the family. In `media-manager.blade.php`, add `first:border-t-0 first:pt-0` to the section (no line at the top of the add page's card), and before the remove button:

```blade
                    @if ($shared && $item->status === \App\Enums\MediaStatus::Ready)
                        <p class="{{ $hint }}">{{ __($item->audience === \App\Enums\Audience::Everyone ? 'family.now_everyone' : 'family.family_only') }}</p>
                        @if ($manages)
                            @php($next = $item->audience === \App\Enums\Audience::Everyone ? 'family' : 'everyone')
                            <button type="button" wire:click="setAudience({{ $item->id }}, '{{ $next }}')" class="{{ $outline }}">{{ __('family.approve_'.$next) }}</button>
                        @endif
                    @endif
```

- [ ] **Step 6: Show them.** `MemorialController::show`: replace the `'media'` line. Compute before `return`:

```php
        $isFamily = $memorial->isFamily($request->user());
        $media = $memorial->media()->visibleTo($request->user(), $memorial)->where('status', MediaStatus::Ready)
            ->when($isFamily, fn ($query) => $query->with('uploader'))->get();
```

and pass `'media' => $media, 'isFamily' => $isFamily, 'names' => $isFamily ? $memorial->familyNames() : [], 'portrait' => $media->first(fn (Media $item): bool => $item->kind === MediaKind::Photo && $item->audience === Audience::Everyone),`.

In `memorial.blade.php`: delete the `@php($portrait = …)` line. After the photo's `figcaption` block, still inside `<figure>`:

```blade
                                            @if ($isFamily && $memorial->takesMembers())
                                                <p class="flex flex-wrap items-center gap-x-2 text-meta text-muted">
                                                    @if ($item->uploaded_by)
                                                        <span>{{ $item->uploaded_by === auth()->id() ? __('family.given_by_you') : __('family.given_by', ['name' => $names[$item->uploaded_by] ?? ($item->uploader?->name ?: __('family.someone'))]) }}</span>
                                                    @endif
                                                    @if ($item->audience !== \App\Enums\Audience::Everyone)
                                                        <span class="rounded-full bg-sage-tint px-2.5 py-0.5 text-label text-ink">{{ __('family.family_only') }}</span>
                                                    @endif
                                                </p>
                                            @endif
```

After the media section's `@endif`:

```blade
                    @if ($isFamily && $memorial->takesMembers())
                        <a href="{{ route('memorials.add', $memorial) }}"
                            class="inline-flex min-h-13 items-center justify-center self-stretch rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised md:self-start">{{ __('family.add_link') }}</a>
                    @endif
```

Route in the `auth` group: `Route::get('/m/{memorial}/add', [MemorialController::class, 'add'])->name('memorials.add');`

```php
    /** Where a member, or the owner, adds photos and their own story. */
    public function add(Memorial $memorial): View
    {
        abort_if(! $memorial->takesMembers() || Gate::denies('contribute', $memorial), 404);

        return view('family.add', ['memorial' => $memorial]);
    }
```

`resources/views/family/add.blade.php`

```blade
<x-layouts.app :title="__('family.add_title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-190 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1">
                <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __('family.add_title') }}</h1>
                <p class="leading-[1.7]">{{ $memorial->name }}</p>
            </div>
            @cannot('update', $memorial)
                <p class="rounded-card bg-sage-tint p-4 leading-[1.7]">{{ __('family.add_wait_note') }}</p>
            @endcannot
            <div class="glass sheet flex flex-col gap-6">
                <livewire:media-manager :memorial="$memorial" />
            </div>
            <a href="{{ route('memorials.show', $memorial) }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('family.back') }}</a>
        </div>
    </div>
</x-layouts.app>
```

- [ ] **Step 7: Run the tests**

Run: `php artisan test --compact tests/Feature/SharedMediaTest.php tests/Feature/MediaUploadTest.php tests/Feature/MemorialMediaTest.php tests/Feature/PortraitTest.php tests/Feature/VideoUploadTest.php`
Expected: PASS. These older files prove that existing photos did not change.

- [ ] **Step 8: Check and commit**

```bash
npm run build && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse && php artisan test --compact
git add -A && git commit -m "feat: family members add photos, hidden from the public until approved"
```

---

### Task 7: Family stories

**Files:**
- Create: a migration, `app/Models/MemorialStory.php`, `database/factories/MemorialStoryFactory.php`, `app/Livewire/StoryEditor.php`, `resources/views/livewire/story-editor.blade.php`
- Modify: `Memorial.php`, `MemorialPolicy.php`, `MemorialController.php`, `memorial.blade.php`, `family/add.blade.php`, `LeaveFamily.php`, `DeleteUser.php`
- Test: `tests/Feature/FamilyStoryTest.php`

**Interfaces:**
- Consumes: `Audience`.
- Produces: policy ability `tellStory`; `Memorial::stories(): HasMany`; `MemorialStory::scopeVisibleTo(Builder, ?User, Memorial)`, `signature(bool $forFamily): string`, `MAX_LENGTH = 5000`.

- [ ] **Step 1: Write the failing test** `tests/Feature/FamilyStoryTest.php`

```php
<?php

use App\Actions\DeleteUser;
use App\Enums\Audience;
use App\Livewire\FamilyManager;
use App\Livewire\StoryEditor;
use App\Models\MemorialStory;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

const STORY = 'নানা আমাকে নদীতে সাঁতার শিখিয়েছিলেন।';

it('keeps a member\'s story in the family until it is approved', function () {
    $page = familyPage(['visibility' => 'public']);
    actingAs(memberOf($page));
    Livewire::test(StoryEditor::class, ['memorial' => $page])->set('body', STORY)->call('save')->assertHasNoErrors();
    get(route('memorials.show', $page))->assertSee(STORY)->assertSee('ইমরান চৌধুরী');

    expect(MemorialStory::sole()->audience)->toBe(Audience::Waiting);
    actingAs(User::factory()->create());
    get(route('memorials.show', $page))->assertDontSee(STORY)->assertDontSee('ইমরান চৌধুরী');
});

it('shows the owner\'s own story to everyone at once', function () {
    $page = familyPage();
    actingAs($page->owner);
    Livewire::test(StoryEditor::class, ['memorial' => $page])->set('body', STORY)->call('save');

    expect(MemorialStory::sole()->audience)->toBe(Audience::Everyone);
});

it('takes an owner with a very long name', function () {
    $page = familyPage();
    $page->owner?->update(['name' => str_repeat('ক', 100)]);
    actingAs($page->owner);

    Livewire::test(StoryEditor::class, ['memorial' => $page])->set('body', STORY)->call('save')->assertHasNoErrors();
    expect(MemorialStory::sole()->author_name)->toBe(str_repeat('ক', 100));
});

it('lets the writer take back their name and their story', function () {
    $page = familyPage(['visibility' => 'public']);
    $member = memberOf($page);
    $other = MemorialStory::factory()->for($page)->create(['audience' => Audience::Everyone]);
    MemorialStory::factory()->for($page)->create(['user_id' => $member->id, 'audience' => Audience::Everyone, 'show_name' => true]);
    actingAs($member);

    $editor = Livewire::test(StoryEditor::class, ['memorial' => $page])->assertSet('showName', true)->set('showName', false)->call('save');
    expect($page->stories()->where('user_id', $member->id)->sole()->only(['show_name', 'audience']))->toBe(['show_name' => false, 'audience' => Audience::Waiting]);
    $editor->call('remove')->assertSet('body', '');
    expect(MemorialStory::sole()->id)->toBe($other->id);
});

it('stops saving once someone is no longer in the family', function () {
    $page = familyPage();
    actingAs(memberOf($page));
    $open = Livewire::test(StoryEditor::class, ['memorial' => $page])->set('body', STORY);
    $page->members()->delete();

    $open->call('save')->assertForbidden();
    expect(MemorialStory::query()->count())->toBe(0);
});

it('names the writer to the public only if they ticked it', function () {
    $page = familyPage(['visibility' => 'public']);
    $story = MemorialStory::factory()->for($page)->create(['audience' => Audience::Everyone, 'show_name' => false]);

    get(route('memorials.show', $page))->assertSee($story->body)->assertSee('পরিবারের একজন')->assertDontSee('ইমরান চৌধুরী');
    $story->update(['show_name' => true]);
    get(route('memorials.show', $page))->assertSee('ইমরান চৌধুরী, নাতি');
});

it('keeps one story each and sends an edited one back for approval', function () {
    $page = familyPage();
    $member = memberOf($page);
    MemorialStory::factory()->for($page)->create(['user_id' => $member->id, 'audience' => Audience::Everyone]);
    actingAs($member);

    Livewire::test(StoryEditor::class, ['memorial' => $page])->call('save');
    expect(MemorialStory::sole()->audience)->toBe(Audience::Everyone);
    Livewire::test(StoryEditor::class, ['memorial' => $page])->set('body', STORY)->call('save');
    expect(MemorialStory::sole()->only(['body', 'audience']))->toBe(['body' => STORY, 'audience' => Audience::Waiting]);
});

it('refuses an empty or too long story', function (string $body) {
    $page = familyPage();
    actingAs(memberOf($page));

    Livewire::test(StoryEditor::class, ['memorial' => $page])->set('body', $body)->call('save')->assertHasErrors('body');
})->with(['', str_repeat('ক', 5001)]);

it('is closed to anyone outside the family', function () {
    $page = familyPage(['visibility' => 'public']);
    actingAs(User::factory()->create());
    Livewire::test(StoryEditor::class, ['memorial' => $page])->assertForbidden();

    $page->update(['owner_id' => null]);
    actingAs(User::factory()->create(['is_admin' => true]));
    Livewire::test(StoryEditor::class, ['memorial' => $page])->assertForbidden();
});

it('goes with a member who takes their things, and stays signed when they do not', function (bool $takeAway) {
    $page = familyPage();
    $member = memberOf($page);
    MemorialStory::factory()->for($page)->create(['user_id' => $member->id]);
    actingAs($member);

    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('leave', $takeAway);
    expect(MemorialStory::query()->count())->toBe($takeAway ? 0 : 1);
})->with([true, false]);

it('forgets the writer\'s name when their account is deleted', function () {
    $page = familyPage();
    $member = memberOf($page);
    $story = MemorialStory::factory()->for($page)->create(['user_id' => $member->id, 'show_name' => true]);

    app(DeleteUser::class)->handle($member);

    expect($story->fresh()?->only(['user_id', 'author_name', 'author_relation']))->toBe(['user_id' => null, 'author_name' => null, 'author_relation' => null])
        ->and($story->fresh()?->signature(true))->toBe('পরিবারের একজন');
});
```

- [ ] **Step 2: Run it**

Run: `php artisan test --compact tests/Feature/FamilyStoryTest.php`
Expected: FAIL, `Class "App\Livewire\StoryEditor" not found`

- [ ] **Step 3: Table, model, factory**

`php artisan make:migration create_memorial_stories_table --no-interaction`

```php
        Schema::create('memorial_stories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memorial_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            // Copied, so the story is still signed after its writer leaves the family.
            $table->string('author_name')->nullable();
            $table->string('author_relation', 40)->nullable();
            $table->boolean('show_name')->default(false);
            $table->string('audience', 10)->default('waiting');
            $table->timestamps();

            $table->unique(['memorial_id', 'user_id']);
            $table->index(['memorial_id', 'audience']);
        });
```

(`down()`: `Schema::dropIfExists('memorial_stories');`)

```php
<?php

namespace App\Models;

use App\Enums\Audience;
use Database\Factories\MemorialStoryFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One relative's memory of the person, shown under the main story. The family always sees who
 * wrote it; the public only when the writer ticked that.
 *
 * @property int $id
 * @property int $memorial_id
 * @property int|null $user_id
 * @property string $body
 * @property string|null $author_name
 * @property string|null $author_relation
 * @property bool $show_name
 * @property Audience $audience
 */
#[Unguarded]
class MemorialStory extends Model
{
    /** @use HasFactory<MemorialStoryFactory> */
    use HasFactory;

    public const MAX_LENGTH = 5000;

    /**
     * Everything for the page's family, else only what is for everyone. As Media::visibleTo.
     *
     * @param  Builder<MemorialStory>  $query
     * @return Builder<MemorialStory>
     */
    public function scopeVisibleTo(Builder $query, ?User $user, Memorial $memorial): Builder
    {
        return $memorial->isFamily($user) ? $query : $query->where('audience', Audience::Everyone);
    }

    /** "Name, relation", or "a family member" when the name may not be shown or is not known. */
    public function signature(bool $forFamily): string
    {
        if (blank($this->author_name) || (! $forFamily && ! $this->show_name)) {
            return (string) __('family.someone');
        }

        return implode(', ', array_filter([$this->author_name, $this->author_relation]));
    }

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['show_name' => 'boolean', 'audience' => Audience::class];
    }
}
```

```php
<?php

namespace Database\Factories;

use App\Enums\Audience;
use App\Models\Memorial;
use App\Models\MemorialStory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A member's story still waiting for approval.
 *
 * @extends Factory<MemorialStory>
 */
class MemorialStoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'memorial_id' => Memorial::factory()->familyOnly(),
            'user_id' => User::factory(),
            'body' => 'ভুল পেলে বকতেন না, পাশে বসে আবার লিখতে বলতেন।',
            'author_name' => 'ইমরান চৌধুরী',
            'author_relation' => 'নাতি',
            'show_name' => false,
            'audience' => Audience::Waiting,
        ];
    }
}
```

`Memorial`:

```php
    /**
     * The family's own memories, oldest first; show only visibleTo() ones.
     *
     * @return HasMany<MemorialStory, $this>
     */
    public function stories(): HasMany
    {
        return $this->hasMany(MemorialStory::class)->orderBy('id');
    }
```

- [ ] **Step 4: Write the policy and `app/Livewire/StoryEditor.php`**

`contribute` is not enough here: it also lets an admin manage photos on a page with no owner, and a story is only the family's.

```php
    /** Write one's own memory: the owner and members, on a page that has an owner. */
    public function tellStory(User $user, Memorial $memorial): bool
    {
        return $memorial->takesMembers() && $memorial->isFamily($user);
    }
```

```php
<?php

namespace App\Livewire;

use App\Enums\Audience;
use App\Models\Memorial;
use App\Models\MemorialStory;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One person's own memory on a page: the owner's is for everyone at once, a member's waits
 * for the owner, and again after each change.
 */
class StoryEditor extends Component
{
    #[Locked]
    public int $memorialId;

    public string $body = '';

    public bool $showName = false;

    public ?string $saved = null;

    public function mount(Memorial $memorial): void
    {
        Gate::authorize('tellStory', $memorial);

        $this->memorialId = $memorial->id;
        $story = $this->story($memorial);
        $this->body = (string) $story?->body;
        $this->showName = (bool) $story?->show_name;
    }

    public function save(): void
    {
        $memorial = $this->memorial();
        $this->saved = null;
        $this->body = trim($this->body);
        $this->validate(['body' => ['required', 'string', 'max:'.MemorialStory::MAX_LENGTH]], [
            'body.required' => __('family.story_required'),
            'body.max' => __('family.story_long'),
        ]);

        /** @var User $user */
        $user = Auth::user();
        $isOwner = $memorial->owner_id === $user->id;
        $member = $isOwner ? null : $memorial->members()->active()->where('user_id', $user->id)->first();

        $story = $this->story($memorial) ?? $memorial->stories()->make(['user_id' => $user->id]);
        $story->fill([
            'body' => $this->body,
            'show_name' => $this->showName,
            'author_name' => $member->name ?? $user->name,
            'author_relation' => $isOwner ? $story->author_relation : $member?->relation,
        ]);
        if (! $story->exists || $story->isDirty(['body', 'show_name'])) {
            $story->audience = $isOwner ? Audience::Everyone : Audience::Waiting;
        }
        $story->save();

        $this->saved = __($story->audience === Audience::Waiting ? 'family.story_waits' : 'family.story_saved');
    }

    public function remove(): void
    {
        $this->story($this->memorial())?->delete();
        $this->reset('body', 'showName', 'saved');
    }

    public function render(): View
    {
        return view('livewire.story-editor', ['exists' => $this->story($this->memorial()) !== null]);
    }

    private function story(Memorial $memorial): ?MemorialStory
    {
        return $memorial->stories()->where('user_id', Auth::id())->first();
    }

    /** The page, checked again on every call. */
    private function memorial(): Memorial
    {
        $memorial = Memorial::query()->findOrFail($this->memorialId);
        Gate::authorize('tellStory', $memorial);

        return $memorial;
    }
}
```

`resources/views/livewire/story-editor.blade.php`

```blade
<section class="flex flex-col gap-4 border-t border-line pt-8" aria-labelledby="own-story-heading">
    <h2 id="own-story-heading" class="font-serif text-2xl font-medium text-ink">{{ __('family.story_heading') }}</h2>
    <form wire:submit="save" novalidate class="flex flex-col gap-4">
        <div class="flex flex-col gap-2">
            <label for="own-story" class="text-label font-medium text-ink">{{ __('family.story_label') }}</label>
            <textarea id="own-story" rows="8" maxlength="{{ \App\Models\MemorialStory::MAX_LENGTH }}" wire:model="body"
                class="w-full rounded-field border border-field bg-surface-raised px-3.5 py-3 text-ui leading-[1.8] text-ink aria-invalid:border-gold"
                @error('body') aria-invalid="true" aria-describedby="own-story-error" @enderror></textarea>
            @error('body') <p id="own-story-error" class="text-meta leading-[1.6] text-gold">@digits($message)</p> @enderror
        </div>
        <label class="flex min-h-11 cursor-pointer items-start gap-3 leading-[1.7]">
            <input type="checkbox" wire:model="showName" class="mt-1 size-5 shrink-0 accent-sage">
            <span>{{ __('family.story_show_name') }}<span class="block text-meta text-muted">{{ __('family.story_show_name_hint') }}</span></span>
        </label>
        <button type="submit" wire:loading.attr="disabled" class="inline-flex min-h-13 cursor-pointer items-center justify-center rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark disabled:cursor-wait disabled:opacity-70 md:self-start">{{ __('family.story_save') }}</button>
        @if ($saved)
            <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ $saved }}</p>
        @endif
    </form>
    @if ($exists)
        <button type="button" wire:click="remove" wire:confirm="{{ __('family.story_remove_confirm') }}" class="min-h-11 cursor-pointer self-start text-ui text-muted underline underline-offset-4 hover:text-ink">{{ __('family.story_remove') }}</button>
    @endif
</section>
```

In `family/add.blade.php`, after `<livewire:media-manager … />`: `<livewire:story-editor :memorial="$memorial" />`.

- [ ] **Step 5: Show, leave, delete**

`MemorialController::show`: `'stories' => $memorial->stories()->visibleTo($request->user(), $memorial)->get(),`. In `memorial.blade.php`, after the main story's section:

```blade
                    @if ($stories->isNotEmpty())
                        <section aria-labelledby="stories-heading" class="flex flex-col gap-5">
                            <h2 id="stories-heading" class="text-2xl md:text-3xl">{{ __('family.stories_heading') }}</h2>
                            @foreach ($stories as $story)
                                <figure class="flex max-w-[70ch] flex-col gap-2">
                                    <blockquote class="text-md leading-[1.85] break-words">{!! nl2br(e($story->body), false) !!}</blockquote>
                                    <figcaption class="flex flex-wrap items-center gap-x-2 text-meta font-medium text-sage">
                                        {{ $story->signature($isFamily) }}
                                        @if ($isFamily && $story->audience !== \App\Enums\Audience::Everyone)
                                            <span class="rounded-full bg-sage-tint px-2.5 py-0.5 text-label font-normal text-ink">{{ __('family.family_only') }}</span>
                                        @endif
                                    </figcaption>
                                </figure>
                            @endforeach
                        </section>
                    @endif
```

`LeaveFamily`, inside `if ($takeAway)`: `$memorial->stories()->where('user_id', $member->user_id)->delete();`

`DeleteUser`, before `$user->delete();`: `MemorialStory::query()->where('user_id', $user->id)->update(['author_name' => null, 'author_relation' => null]);`

- [ ] **Step 6: Run the tests**

Run: `php artisan test --compact tests/Feature/FamilyStoryTest.php tests/Feature/FamilyRequestTest.php tests/Feature/MemorialPageTest.php`
Expected: PASS

- [ ] **Step 7: Check and commit**

```bash
npm run build && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse && php artisan test --compact
git add -A && git commit -m "feat: each family member can add one story"
```

---

### Task 8: The owner looks and decides

**Files:**
- Create: `app/Livewire/ApproveContributions.php`, `resources/views/livewire/approve-contributions.blade.php`, `resources/views/family/approve.blade.php`
- Modify: `app/Models/{Media,MemorialStory}.php`, `StoryEditor.php`, `MediaManager.php`, `lang/{bn,en}/family.php`, `MemorialPolicy.php`, `MemorialController.php`, `memorial.blade.php`, `routes/web.php`
- Test: `tests/Feature/ApproveContributionsTest.php`

**Interfaces:**
- Produces: policy ability `approve`; `Media::fingerprint(): string`, `MemorialStory::fingerprint(): string`; `ApproveContributions::decide(string $type, int $id, string $audience, string $seen = '')`, `remove(string $type, int $id)`, `approveAll(array $media, array $stories)` (id => fingerprint); route `memorials.approve`.

- [ ] **Step 1: Write the failing test** `tests/Feature/ApproveContributionsTest.php`

```php
<?php

use App\Enums\Audience;
use App\Livewire\ApproveContributions;
use App\Livewire\MediaManager;
use App\Models\Media;
use App\Models\MemorialStory;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => Storage::fake('public'));

it('lets the owner choose everyone, only the family, or delete', function () {
    $page = familyPage();
    [$a, $b, $c] = Media::factory()->count(3)->for($page)->create(['audience' => Audience::Waiting])->all();
    $story = MemorialStory::factory()->for($page)->create();
    actingAs($page->owner);

    Livewire::test(ApproveContributions::class, ['memorial' => $page])->assertSee(__('family.approve_consent'))
        ->call('decide', 'media', $a->id, 'everyone', $a->fingerprint())
        ->call('decide', 'media', $b->id, 'family')
        ->call('remove', 'media', $c->id)
        ->call('decide', 'story', $story->id, 'everyone', $story->fingerprint())
        ->assertSee(__('family.approve_none'));

    expect($a->fresh()?->audience)->toBe(Audience::Everyone)->and($b->fresh()?->audience)->toBe(Audience::Family)
        ->and($c->fresh())->toBeNull()->and($story->fresh()?->audience)->toBe(Audience::Everyone);
});

it('can take a story back to the family later', function () {
    $page = familyPage();
    $story = MemorialStory::factory()->for($page)->create(['audience' => Audience::Everyone]);
    actingAs($page->owner);

    Livewire::test(ApproveContributions::class, ['memorial' => $page])->assertSee($story->body)->call('decide', 'story', $story->id, 'family');
    expect($story->fresh()?->audience)->toBe(Audience::Family);
});

it('approves all that was on the screen, not what arrived since or was kept back', function () {
    $page = familyPage();
    $seen = Media::factory()->for($page)->create(['audience' => Audience::Waiting]);
    $kept = Media::factory()->for($page)->create(['audience' => Audience::Family]);
    $late = Media::factory()->for($page)->create(['audience' => Audience::Waiting]);
    $elsewhere = Media::factory()->for(familyPage())->create(['audience' => Audience::Waiting]);
    actingAs($page->owner);

    Livewire::test(ApproveContributions::class, ['memorial' => $page])->call('approveAll', [$seen->id => $seen->fingerprint(), $kept->id => $kept->fingerprint(), $elsewhere->id => $elsewhere->fingerprint()], []);

    expect($seen->fresh()?->audience)->toBe(Audience::Everyone)->and($kept->fresh()?->audience)->toBe(Audience::Family)
        ->and($late->fresh()?->audience)->toBe(Audience::Waiting)->and($elsewhere->fresh()?->audience)->toBe(Audience::Waiting);
});

it('will not touch another page or set a photo back to waiting', function () {
    $page = familyPage();
    $mine = Media::factory()->for($page)->create(['audience' => Audience::Everyone]);
    $other = Media::factory()->for(familyPage())->create(['audience' => Audience::Waiting]);
    actingAs($page->owner);

    Livewire::test(ApproveContributions::class, ['memorial' => $page])
        ->call('decide', 'media', $other->id, 'everyone', $other->fingerprint())->call('remove', 'media', $other->id)->call('decide', 'media', $mine->id, 'waiting');

    expect($other->fresh()?->audience)->toBe(Audience::Waiting)->and($mine->fresh()?->audience)->toBe(Audience::Everyone);
});

it('never shows everyone words the owner has not seen', function () {
    $page = familyPage();
    $story = MemorialStory::factory()->for($page)->create();
    $photo = Media::factory()->for($page)->create(['audience' => Audience::Waiting, 'caption' => 'আগের লেখা']);
    $unchanged = Media::factory()->for($page)->create(['audience' => Audience::Waiting]);
    [$seenStory, $seenPhoto] = [$story->fingerprint(), $photo->fingerprint()];
    actingAs($page->owner);
    $screen = Livewire::test(ApproveContributions::class, ['memorial' => $page]);
    $story->update(['body' => 'বদলানো কথা']);
    $photo->update(['caption' => 'বদলানো লেখা']);

    $screen->call('decide', 'story', $story->id, 'everyone', $seenStory)->assertHasErrors('story-'.$story->id)->assertSee('বদলানো কথা')
        ->call('decide', 'media', $photo->id, 'everyone')->assertHasErrors('media-'.$photo->id)
        ->call('approveAll', [$photo->id => $seenPhoto, $unchanged->id => $unchanged->fingerprint()], [$story->id => $seenStory]);
    expect($story->fresh()?->audience)->toBe(Audience::Waiting)->and($photo->fresh()?->audience)->toBe(Audience::Waiting)
        ->and($unchanged->fresh()?->audience)->toBe(Audience::Everyone);

    $screen->call('decide', 'story', $story->id, 'everyone', $story->fingerprint())->assertHasNoErrors();
    expect($story->fresh()?->audience)->toBe(Audience::Everyone);
});

it('counts a changed choice about the name as a change', function () {
    $story = MemorialStory::factory()->create(['show_name' => false]);
    $seen = $story->fingerprint();

    expect($story->fill(['show_name' => true])->fingerprint())->not->toBe($seen);
});

it('shows everyone the caption that was on the edit screen', function () {
    $page = familyPage();
    $photo = Media::factory()->for($page)->create(['audience' => Audience::Waiting, 'caption' => 'যা দেখা গেছে']);
    actingAs($page->owner);
    $screen = Livewire::test(MediaManager::class, ['memorial' => $page]);
    $photo->update(['caption' => 'না দেখা লেখা']);
    $late = Media::factory()->for($page)->create(['audience' => Audience::Waiting, 'caption' => 'পরে এসেছে']);

    $screen->call('setAudience', $photo->id, 'everyone')->assertSet("captions.{$late->id}", 'পরে এসেছে');
    expect($photo->fresh()?->only(['caption', 'audience']))->toBe(['caption' => 'যা দেখা গেছে', 'audience' => Audience::Everyone]);
});

it('links the screen for the owner only', function () {
    $page = familyPage(['visibility' => 'public']);
    $link = route('memorials.approve', $page);
    actingAs(memberOf($page));
    get(route('memorials.show', $page))->assertDontSee($link);
    actingAs($page->owner);
    get(route('memorials.show', $page))->assertSee($link);
    get($link)->assertOk();
});

it('is the owner\'s alone', function () {
    $page = familyPage();
    foreach ([memberOf($page), User::factory()->create(['is_admin' => true])] as $user) {
        actingAs($user);
        get(route('memorials.approve', $page))->assertNotFound();
        Livewire::test(ApproveContributions::class, ['memorial' => $page])->assertForbidden();
    }
});
```

- [ ] **Step 2: Run it**

Run: `php artisan test --compact tests/Feature/ApproveContributionsTest.php`
Expected: FAIL, `Class "App\Livewire\ApproveContributions" not found`

- [ ] **Step 3: Policy, route, component**

```php
    /** Decide who sees what the family added. */
    public function approve(User $user, Memorial $memorial): bool
    {
        return $this->owns($user, $memorial) && $memorial->takesMembers();
    }
```

`Route::get('/m/{memorial}/approve', [MemorialController::class, 'approve'])->name('memorials.approve');` in the `auth` group, and:

```php
    public function approve(Memorial $memorial): View
    {
        abort_if(Gate::denies('approve', $memorial), 404);

        return view('family.approve', ['memorial' => $memorial]);
    }
```

`app/Livewire/ApproveContributions.php`

```php
<?php

namespace App\Livewire;

use App\Enums\Audience;
use App\Enums\MediaStatus;
use App\Models\Media;
use App\Models\Memorial;
use App\Models\MemorialStory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * What relatives added, for the owner to decide: everyone, only the family, or gone. Nothing
 * a member adds reaches the public any other way.
 */
class ApproveContributions extends Component
{
    #[Locked]
    public int $memorialId;

    public function mount(Memorial $memorial): void
    {
        Gate::authorize('approve', $memorial);

        $this->memorialId = $memorial->id;
    }

    /** $seen is the fingerprint of what the screen showed; only showing everyone needs it. */
    public function decide(string $type, int $id, string $audience, string $seen = ''): void
    {
        if ($audience === Audience::Everyone->value) {
            $this->showEveryone($type, $id, $seen);
        } elseif ($audience === Audience::Family->value) {
            $this->item($type, $id)?->update(['audience' => Audience::Family]);
        }
    }

    public function remove(string $type, int $id): void
    {
        $this->item($type, $id)?->delete();
    }

    /**
     * Show everyone all that was on the screen. The screen sends what it showed, so what arrived
     * or changed since is never approved unseen.
     *
     * @param  array<int, string>  $media  Fingerprint by id.
     * @param  array<int, string>  $stories  Fingerprint by id.
     */
    public function approveAll(array $media, array $stories): void
    {
        foreach (['media' => $media, 'story' => $stories] as $type => $shown) {
            foreach ($shown as $id => $seen) {
                $this->showEveryone($type, (int) $id, (string) $seen, onlyWaiting: true);
            }
        }
    }

    public function render(): View
    {
        $memorial = $this->memorial();
        $stories = $memorial->stories()->get();

        return view('livewire.approve-contributions', [
            'memorial' => $memorial,
            'names' => $memorial->familyNames(),
            'media' => $memorial->media()->with('uploader')->where('audience', Audience::Waiting)->where('status', MediaStatus::Ready)->get(),
            'stories' => $stories->where('audience', Audience::Waiting),
            'decided' => $stories->where('audience', '!=', Audience::Waiting),
        ]);
    }

    /** Its writer may have changed it since the owner looked: then it is shown again, not approved. */
    private function showEveryone(string $type, int $id, string $seen, bool $onlyWaiting = false): void
    {
        DB::transaction(function () use ($type, $id, $seen, $onlyWaiting): void {
            $item = $this->item($type, $id, lock: true);
            if ($item === null || ($onlyWaiting && $item->audience !== Audience::Waiting)) {
                return;
            }
            if (! hash_equals($item->fingerprint(), $seen)) {
                $this->addError($type.'-'.$id, __('family.approve_changed'));

                return;
            }

            $item->update(['audience' => Audience::Everyone]);
        });
    }

    private function item(string $type, int $id, bool $lock = false): Media|MemorialStory|null
    {
        $memorial = $this->memorial();

        return match ($type) {
            'media' => $memorial->media()->whereKey($id)->when($lock, fn ($query) => $query->lockForUpdate())->first(),
            'story' => $memorial->stories()->whereKey($id)->when($lock, fn ($query) => $query->lockForUpdate())->first(),
            default => null,
        };
    }

    /** The page, checked again on every call. */
    private function memorial(): Memorial
    {
        $memorial = Memorial::query()->findOrFail($this->memorialId);
        Gate::authorize('approve', $memorial);

        return $memorial;
    }
}
```

`Media`:

```php
    /** Of the words shown with it, so an owner approves only what they saw. The file never changes. */
    public function fingerprint(): string
    {
        return hash('sha256', (string) $this->caption);
    }
```

`MemorialStory`:

```php
    /** Of what everyone would read, so an owner approves only what they saw. */
    public function fingerprint(): string
    {
        return hash('sha256', ($this->show_name ? '1' : '0').$this->body);
    }
```

`StoryEditor::save()` and `MediaManager::saveCaption()` read the row inside `DB::transaction` with `lockForUpdate()`: an approval at the same moment would otherwise stay on the new words. In `MediaManager::setAudience()`, showing everyone also saves the caption on the screen, and `render()` adds the captions of photos that arrived since.

`lang/{bn,en}/family.php`, after `approve_all`:

```php
    'approve_changed' => 'আপনি দেখার পর এটি বদলেছে। এখন যা আছে, দেখে আবার অনুমতি দিন।',
    'approve_changed' => 'This changed after you looked. Read it as it is now, then decide again.',
```

- [ ] **Step 4: Views.** Match `design/family-members/06`. `family/approve.blade.php`:

```blade
<x-layouts.app :title="__('family.approve_title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <livewire:approve-contributions :memorial="$memorial" />
        </div>
    </div>
</x-layouts.app>
```

`livewire/approve-contributions.blade.php`

```blade
@php
    use App\Enums\Audience;
    use App\Enums\MediaKind;

    $main = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-4 text-ui font-medium text-surface-raised hover:bg-sage-dark';
    $outline = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid px-4 text-ui font-medium text-sage hover:bg-sage-tint';
    $quiet = 'min-h-11 cursor-pointer self-center text-ui text-muted underline underline-offset-4 hover:text-ink';
@endphp
<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-1 text-center">
        <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __('family.approve_title') }}</h1>
        <p class="leading-[1.7]">{{ $memorial->name }}</p>
    </div>

    @if ($media->isEmpty() && $stories->isEmpty())
        <p class="glass sheet text-center leading-[1.7]">{{ __('family.approve_none') }}</p>
    @else
        <p class="rounded-card bg-sage-tint p-4 leading-[1.7]">{{ __('family.approve_consent') }}</p>

        @foreach ($media as $item)
            @php($by = __('family.given_by', ['name' => $names[$item->uploaded_by] ?? ($item->uploader?->name ?: __('family.someone'))]))
            <article wire:key="media-{{ $item->id }}" class="glass sheet flex flex-col gap-3">
                @if ($item->kind === MediaKind::Video)
                    <video controls playsinline preload="none" poster="{{ $item->thumbUrl() }}" src="{{ $item->url() }}" aria-label="{{ $item->caption ?? $by }}" class="max-h-[70vh] w-full rounded-card bg-black object-contain"></video>
                @else
                    <img src="{{ $item->url() }}" alt="{{ $item->caption ?? $by }}" loading="lazy" width="{{ $item->width }}" height="{{ $item->height }}" class="h-auto w-full rounded-card">
                @endif
                @if ($item->caption)<p class="leading-[1.7]">{{ $item->caption }}</p>@endif
                <p class="text-meta text-muted">{{ $by }}</p>
                @error('media-'.$item->id) <p role="alert" class="text-meta leading-[1.6] text-gold">{{ $message }}</p> @enderror
                <div class="grid grid-cols-2 gap-2.5">
                    <button type="button" wire:click="decide('media', {{ $item->id }}, 'everyone', '{{ $item->fingerprint() }}')" class="{{ $main }}">{{ __('family.approve_everyone') }}</button>
                    <button type="button" wire:click="decide('media', {{ $item->id }}, 'family')" class="{{ $outline }}">{{ __('family.approve_family') }}</button>
                </div>
                <button type="button" wire:click="remove('media', {{ $item->id }})" wire:confirm="{{ __('family.approve_remove_confirm') }}" class="{{ $quiet }}">{{ __('family.approve_remove') }}</button>
            </article>
        @endforeach

        @foreach ($stories as $story)
            <article wire:key="story-{{ $story->id }}" class="glass sheet flex flex-col gap-3">
                <p class="leading-[1.85] break-words">{!! nl2br(e($story->body), false) !!}</p>
                <p class="text-meta text-muted">{{ $story->signature(true) }} · {{ __($story->show_name ? 'family.approve_named' : 'family.approve_unnamed') }}</p>
                @error('story-'.$story->id) <p role="alert" class="text-meta leading-[1.6] text-gold">{{ $message }}</p> @enderror
                <div class="grid grid-cols-2 gap-2.5">
                    <button type="button" wire:click="decide('story', {{ $story->id }}, 'everyone', '{{ $story->fingerprint() }}')" class="{{ $main }}">{{ __('family.approve_everyone') }}</button>
                    <button type="button" wire:click="decide('story', {{ $story->id }}, 'family')" class="{{ $outline }}">{{ __('family.approve_family') }}</button>
                </div>
                <button type="button" wire:click="remove('story', {{ $story->id }})" wire:confirm="{{ __('family.approve_remove_confirm') }}" class="{{ $quiet }}">{{ __('family.approve_remove') }}</button>
            </article>
        @endforeach

        @if ($media->count() + $stories->count() > 1)
            <button type="button" wire:click="approveAll({{ Js::from($media->mapWithKeys(fn ($item) => [$item->id => $item->fingerprint()])) }}, {{ Js::from($stories->mapWithKeys(fn ($story) => [$story->id => $story->fingerprint()])) }})" class="{{ $main }}">{{ __('family.approve_all') }}</button>
        @endif
    @endif

    @if ($decided->isNotEmpty())
        <section class="glass sheet flex flex-col gap-3" aria-labelledby="decided-heading">
            <h2 id="decided-heading" class="font-serif text-xl font-medium text-ink">{{ __('family.approve_stories') }}</h2>
            <ul class="flex flex-col divide-y divide-line">
                @foreach ($decided as $story)
                    @php($next = $story->audience === Audience::Everyone ? 'family' : 'everyone')
                    <li wire:key="decided-{{ $story->id }}" class="flex flex-col gap-2 py-4">
                        <p class="leading-[1.8] break-words">{!! nl2br(e($story->body), false) !!}</p>
                        <p class="text-meta text-muted">{{ $story->signature(true) }} · {{ __($next === 'family' ? 'family.now_everyone' : 'family.family_only') }}</p>
                        <div class="flex flex-wrap items-center gap-x-5">
                            <button type="button" wire:click="decide('story', {{ $story->id }}, '{{ $next }}', '{{ $story->fingerprint() }}')" class="min-h-11 cursor-pointer text-ui font-medium text-sage underline underline-offset-4">{{ __('family.approve_'.$next) }}</button>
                            <button type="button" wire:click="remove('story', {{ $story->id }})" wire:confirm="{{ __('family.approve_remove_confirm') }}" class="{{ $quiet }}">{{ __('family.approve_remove') }}</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    <a href="{{ route('memorials.show', $memorial) }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('family.back') }}</a>
</div>
```

In `memorial.blade.php`, after the `memorials.members` link:

```blade
                    @can('approve', $memorial)
                        <a href="{{ route('memorials.approve', $memorial) }}"
                            class="inline-flex min-h-11 items-center gap-2 self-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage md:self-start">{{ __('family.approve_title') }}</a>
                    @endcan
```

- [ ] **Step 5: Run the tests**

Run: `php artisan test --compact tests/Feature/ApproveContributionsTest.php tests/Feature/SharedMediaTest.php`
Expected: PASS

- [ ] **Step 6: Check and commit**

```bash
npm run build && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse && php artisan test --compact
git add -A && git commit -m "feat: owner decides who sees what the family added"
```

---

### Task 9: A member asks an admin for the page

**Files:**
- Create: `app/Http/Controllers/PageRequestController.php`, `app/Livewire/Admin/TransferQueue.php`, `resources/views/family/ask.blade.php`, `resources/views/admin/transfers.blade.php`, `resources/views/livewire/admin/transfer-queue.blade.php`
- Modify: `MemorialPolicy.php`, `routes/web.php`, `components/admin/shell.blade.php`, `family-manager.blade.php`, `MyMemorialsController.php`, `my-memorials.blade.php`, `lang/{bn,en}/admin.php`
- Test: `tests/Feature/PageRequestTest.php`

**Interfaces:**
- Consumes: `TransferMemorial::handle()`, `MemorialTransfer`.
- Produces: policy ability `requestPage`; routes `memorials.ask`, `memorials.ask.store`, `requests.answer`, `admin.transfers`; `TransferQueue::approve(int $id)`, `decline(int $id)`, `waitingCount(): int`.

- [ ] **Step 1: Write the failing test** `tests/Feature/PageRequestTest.php`

```php
<?php

use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Livewire\Admin\TransferQueue;
use App\Models\MemorialTransfer;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

const ASK = ['cause' => 'died', 'reason' => 'তিনি গত মাসে মারা গেছেন।'];

it('lets a member ask, and changes nothing yet', function () {
    $page = familyPage();
    $member = memberOf($page);
    actingAs($member);

    get(route('memorials.ask', $page))->assertOk();
    post(route('memorials.ask.store', $page), ASK)->assertRedirect(route('memorials.members', $page));
    post(route('memorials.ask.store', $page), ASK)->assertRedirect()->assertSessionHas('status', __('family.ask_waiting'));

    expect(MemorialTransfer::sole()->only(['kind', 'to_user_id', 'status']))
        ->toBe(['kind' => TransferKind::Request, 'to_user_id' => $member->id, 'status' => TransferStatus::Pending])
        ->and($page->fresh()?->owner_id)->toBe($page->owner_id);
});

it('needs a cause and a reason', function () {
    $page = familyPage();
    actingAs(memberOf($page));

    post(route('memorials.ask.store', $page), ['cause' => 'x'])
        ->assertSessionHasErrors(['cause' => __('family.ask_cause_required'), 'reason' => __('family.ask_reason_required')]);
    expect(MemorialTransfer::query()->count())->toBe(0);
});

it('is closed to strangers and to the owner', function () {
    $page = familyPage(['visibility' => 'public']);
    foreach ([User::factory()->create(), $page->owner] as $user) {
        actingAs($user);
        get(route('memorials.ask', $page))->assertNotFound();
        post(route('memorials.ask.store', $page), ASK)->assertNotFound();
    }
    expect(MemorialTransfer::query()->count())->toBe(0);
});

it('tells the owner, whose answer the admin sees', function () {
    $page = familyPage();
    $member = memberOf($page, ['name' => 'নাসরিন আক্তার']);
    $request = MemorialTransfer::factory()->request()->for($page)->create(['from_user_id' => $page->owner_id, 'to_user_id' => $member->id]);

    actingAs($page->owner);
    get(route('my.memorials'))->assertSee('নাসরিন আক্তার')->assertSee(__('family.ask_object'));
    post(route('requests.answer', $request), ['answer' => 'objects'])->assertRedirect(route('my.memorials'));

    actingAs(User::factory()->create(['is_admin' => true]));
    get(route('admin.transfers'))->assertOk()->assertSee('নাসরিন আক্তার')->assertSee(__('admin.transfers.objects'));
});

it('lets the owner change their answer until an admin decides', function () {
    $page = familyPage();
    $request = MemorialTransfer::factory()->request()->for($page)->create(['to_user_id' => memberOf($page)->id]);
    actingAs($page->owner);

    post(route('requests.answer', $request), ['answer' => 'agrees']);
    get(route('my.memorials'))->assertSee(__('family.ask_you_agreed'))->assertSee('value="objects"', false)->assertDontSee('value="agrees"', false);
    post(route('requests.answer', $request), ['answer' => 'objects']);
    expect($request->fresh()?->owner_answer)->toBe('objects');

    $request->update(['status' => TransferStatus::Declined]);
    post(route('requests.answer', $request), ['answer' => 'agrees'])->assertNotFound();
    get(route('my.memorials'))->assertDontSee('value="agrees"', false);
    expect($request->fresh()?->owner_answer)->toBe('objects');
});

it('lets only the owner answer', function () {
    $page = familyPage();
    $member = memberOf($page);
    $request = MemorialTransfer::factory()->request()->for($page)->create(['to_user_id' => $member->id]);
    actingAs($member);

    post(route('requests.answer', $request), ['answer' => 'agrees'])->assertNotFound();
    post(route('offers.accept', $request));
    expect($request->fresh()?->owner_answer)->toBeNull()->and($page->fresh()?->owner_id)->toBe($page->owner_id);
});

it('moves the page when the admin approves, and never when the member has left', function () {
    $page = familyPage();
    $old = $page->owner_id;
    $member = memberOf($page);
    $request = MemorialTransfer::factory()->request()->for($page)->create(['to_user_id' => $member->id]);
    actingAs(User::factory()->create(['is_admin' => true]));

    $page->members()->update(['status' => 'declined']);
    Livewire::test(TransferQueue::class)->call('approve', $request->id);
    expect($page->fresh()?->owner_id)->toBe($old);

    $page->members()->update(['status' => 'active']);
    Livewire::test(TransferQueue::class)->call('approve', $request->id);
    expect($page->fresh()?->owner_id)->toBe($member->id)->and($request->fresh()?->status)->toBe(TransferStatus::Accepted)
        ->and($request->fresh()?->reason)->toBe(ASK['reason'])
        ->and($page->members()->active()->pluck('user_id')->all())->toBe([$old]);
});

it('leaves the page with its owner when the admin declines, for good', function () {
    $page = familyPage();
    $request = MemorialTransfer::factory()->request()->for($page)->create(['to_user_id' => memberOf($page)->id]);
    actingAs($admin = User::factory()->create(['is_admin' => true]));

    Livewire::test(TransferQueue::class)->call('decline', $request->id)->call('approve', $request->id);

    expect($page->fresh()?->owner_id)->toBe($page->owner_id)
        ->and($request->fresh()?->only(['status', 'decided_by']))->toBe(['status' => TransferStatus::Declined, 'decided_by' => $admin->id]);
});

it('does not let the queue decide an owner\'s own offer', function () {
    $page = familyPage();
    $offer = MemorialTransfer::factory()->for($page)->create(['from_user_id' => $page->owner_id, 'to_user_id' => memberOf($page)->id]);
    actingAs(User::factory()->create(['is_admin' => true]));

    Livewire::test(TransferQueue::class)->call('approve', $offer->id)->call('decline', $offer->id);

    expect($page->fresh()?->owner_id)->toBe($page->owner_id)->and($offer->fresh()?->status)->toBe(TransferStatus::Pending);
});

it('shows how long the owner has been silent', function () {
    MemorialTransfer::factory()->request()->for(familyPage())->create(['to_user_id' => User::factory()]);
    actingAs(User::factory()->create(['is_admin' => true]));

    Livewire::test(TransferQueue::class)->assertSee(__('admin.transfers.wait_more'));
    travel(15)->days();
    Livewire::test(TransferQueue::class)->assertDontSee(__('admin.transfers.wait_more'))->assertSee('১৫ দিন');
});

it('works on a page whose owner\'s account is gone', function () {
    $page = familyPage();
    $member = memberOf($page);
    $page->owner?->delete();
    actingAs($member);

    post(route('memorials.ask.store', $page), ASK)->assertRedirect();
    expect(MemorialTransfer::query()->count())->toBe(1);
});

it('keeps the queue for admins', function () {
    actingAs(User::factory()->create());

    get(route('admin.transfers'))->assertForbidden();
    Livewire::test(TransferQueue::class)->assertForbidden();
});

it('stops an admin who has lost the right while the queue was open', function () {
    $page = familyPage();
    $request = MemorialTransfer::factory()->request()->for($page)->create(['to_user_id' => memberOf($page)->id]);
    actingAs(User::factory()->create(['is_admin' => true]));
    $open = [Livewire::test(TransferQueue::class), Livewire::test(TransferQueue::class)];
    actingAs(User::factory()->create());

    $open[0]->call('approve', $request->id)->assertForbidden();
    $open[1]->call('decline', $request->id)->assertForbidden();
    expect($request->fresh()?->status)->toBe(TransferStatus::Pending);
});
```

- [ ] **Step 2: Run it**

Run: `php artisan test --compact tests/Feature/PageRequestTest.php`
Expected: FAIL, `Route [memorials.ask] not defined`

- [ ] **Step 3: Policy, controller, routes**

```php
    /** Ask an admin for the page: a member, also when the owner's account is gone. */
    public function requestPage(User $user, Memorial $memorial): bool
    {
        return ! $this->owns($user, $memorial) && $memorial->hasActiveMember($user);
    }
```

`app/Http/Controllers/PageRequestController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Enums\TransferCause;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Models\Memorial;
use App\Models\MemorialTransfer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** A member asks an admin for a page whose owner has died or cannot be reached; the owner may answer. */
class PageRequestController extends Controller
{
    public function create(Memorial $memorial): View
    {
        abort_if(Gate::denies('requestPage', $memorial), 404);

        return view('family.ask', ['memorial' => $memorial, 'waiting' => $this->pending($memorial)]);
    }

    public function store(Request $request, Memorial $memorial): RedirectResponse
    {
        abort_if(Gate::denies('requestPage', $memorial), 404);

        /** @var array{cause: string, reason: string} $fields */
        $fields = $request->validate([
            'cause' => ['required', Rule::enum(TransferCause::class)],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'cause' => __('family.ask_cause_required'),
            'reason.required' => __('family.ask_reason_required'),
        ]);

        $sent = DB::transaction(function () use ($request, $memorial, $fields): bool {
            $memorial = Memorial::query()->lockForUpdate()->findOrFail($memorial->id);
            if ($this->pending($memorial)) {
                return false;
            }
            $memorial->transfers()->create([
                'from_user_id' => $memorial->owner_id,
                'to_user_id' => $request->user()?->id,
                'kind' => TransferKind::Request,
                'status' => TransferStatus::Pending,
                'cause' => $fields['cause'],
                'reason' => trim($fields['reason']),
            ]);

            return true;
        });

        return redirect()->route('memorials.members', $memorial)->with('status', __($sent ? 'family.ask_sent' : 'family.ask_waiting'));
    }

    /** The owner agrees or objects, and may change their mind; an admin still decides. */
    public function answer(Request $request, MemorialTransfer $transfer): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || $transfer->kind !== TransferKind::Request || $transfer->status !== TransferStatus::Pending
            || $transfer->memorial->owner_id !== $user->id, 404);

        $request->validate(['answer' => ['required', Rule::in([MemorialTransfer::AGREES, MemorialTransfer::OBJECTS])]]);
        // Only while it still waits: an admin may have decided meanwhile.
        MemorialTransfer::query()->live()->whereKey($transfer->id)->update(['owner_answer' => $request->input('answer')]);

        return redirect()->route('my.memorials')->with('status', __('family.ask_answered'));
    }

    private function pending(Memorial $memorial): bool
    {
        return $memorial->transfers()->live()->where('kind', TransferKind::Request)->exists();
    }
}
```

Routes, `auth` group:

```php
    Route::get('/m/{memorial}/ask', [PageRequestController::class, 'create'])->name('memorials.ask');
    Route::post('/m/{memorial}/ask', [PageRequestController::class, 'store'])->middleware('throttle:10,1')->name('memorials.ask.store');
    Route::post('/my/requests/{transfer}/answer', [PageRequestController::class, 'answer'])->name('requests.answer');
```

Admin group: `Route::view('/transfers', 'admin.transfers')->name('transfers');`

- [ ] **Step 4: Admin queue** `app/Livewire/Admin/TransferQueue.php`

```php
<?php

namespace App\Livewire\Admin;

use App\Actions\TransferMemorial;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Models\Memorial;
use App\Models\MemorialTransfer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Members asking for a page whose owner has died or cannot be reached. The admin sees the
 * reason, the owner's answer and how long it has waited, and nothing from inside the page.
 */
class TransferQueue extends Component
{
    public function mount(): void
    {
        Gate::authorize('admin');
    }

    /** Nothing happens when it was already decided or the person is no longer a member. */
    public function approve(int $id, TransferMemorial $transfer): void
    {
        Gate::authorize('admin');
        $pageId = $this->pending()->whereKey($id)->value('memorial_id');

        DB::transaction(function () use ($id, $pageId, $transfer): void {
            // The page first, as when a member leaves, then the request as it is now.
            $memorial = Memorial::query()->lockForUpdate()->find($pageId);
            $request = $this->pending()->lockForUpdate()->find($id);
            if ($memorial === null || $request?->to === null || ! $memorial->hasActiveMember($request->to)) {
                return;
            }

            $transfer->handle($memorial, $request->to, TransferKind::Request, Auth::user(), asked: $request);
        });
    }

    public function decline(int $id): void
    {
        Gate::authorize('admin');

        $this->pending()->whereKey($id)->update(['status' => TransferStatus::Declined, 'decided_by' => Auth::id(), 'decided_at' => now()]);
    }

    public function render(): View
    {
        $requests = $this->pending()->with(['memorial.members', 'to'])->oldest('id')->get();

        return view('livewire.admin.transfer-queue', ['requests' => $requests]);
    }

    /** Waiting requests, for the admin menu. */
    public static function waitingCount(): int
    {
        return MemorialTransfer::query()->live()->where('kind', TransferKind::Request)->count();
    }

    /** @return Builder<MemorialTransfer> */
    private function pending(): Builder
    {
        return MemorialTransfer::query()->live()->where('kind', TransferKind::Request);
    }
}
```

`resources/views/admin/transfers.blade.php`

```blade
<x-admin.shell :title="__('admin.nav.transfers')">
    <livewire:admin.transfer-queue />
</x-admin.shell>
```

`resources/views/livewire/admin/transfer-queue.blade.php`

```blade
<div class="flex flex-col gap-6">
    <p class="max-w-[60ch] leading-[1.7]">{{ __('admin.transfers.intro') }}</p>
    @if ($requests->isEmpty())
        <p class="text-meta text-muted">{{ __('admin.transfers.empty') }}</p>
    @else
        <ul class="flex flex-col gap-3">
            @foreach ($requests as $request)
                @php
                    $member = $request->memorial->members->firstWhere('user_id', $request->to_user_id);
                    $days = (int) $request->created_at->diffInDays(now());
                    $answer = $request->owner_answer;
                @endphp
                <li wire:key="transfer-{{ $request->id }}" class="flex flex-col gap-3 rounded-card border border-line bg-surface p-4">
                    <a href="{{ route('admin.memorials.edit', $request->memorial) }}" class="self-start text-ui font-medium text-sage underline underline-offset-4">{{ $request->memorial->name }}</a>
                    <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-meta">
                        <dt class="text-muted">{{ __('admin.transfers.who') }}</dt>
                        <dd class="text-ink">{{ $member?->label() }} · {{ $member?->relation }}@if ($request->to?->phone) · @digits(\App\Support\Phone::local($request->to->phone))@endif</dd>
                        <dt class="text-muted">{{ __('admin.transfers.why') }}</dt>
                        <dd class="text-ink">{{ __('family.causes.'.$request->cause?->value) }}</dd>
                        <dt class="text-muted">{{ __('admin.transfers.owner') }}</dt>
                        <dd class="text-ink">{{ __('admin.transfers.'.($request->memorial->owner_id === null ? 'no_owner' : ($answer ?? 'silent'))) }}</dd>
                        <dt class="text-muted">{{ __('admin.transfers.waited') }}</dt>
                        <dd class="text-ink">@digits(__('admin.transfers.days', ['days' => $days]))</dd>
                    </dl>
                    <p class="max-w-[70ch] leading-[1.8] break-words">{!! nl2br(e((string) $request->reason), false) !!}</p>
                    @if ($request->memorial->owner_id !== null && $answer === null && $days < \App\Models\MemorialTransfer::OWNER_ANSWER_DAYS)
                        <p class="text-meta text-gold">{{ __('admin.transfers.wait_more') }}</p>
                    @endif
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                        <button type="button" wire:click="approve({{ $request->id }})" wire:confirm="{{ __('admin.transfers.approve_confirm') }}" class="inline-flex min-h-11 cursor-pointer items-center rounded-button border border-sage-mid px-4 text-ui text-sage hover:bg-sage-tint">{{ __('admin.transfers.approve') }}</button>
                        <button type="button" wire:click="decline({{ $request->id }})" wire:confirm="{{ __('admin.transfers.decline_confirm') }}" class="min-h-11 cursor-pointer text-ui text-muted underline underline-offset-4 hover:text-ink">{{ __('admin.transfers.decline') }}</button>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
```

`components/admin/shell.blade.php`: add `'admin.transfers' => \App\Livewire\Admin\TransferQueue::waitingCount(),` to `$waiting` and `'admin.transfers' => 'admin.nav.transfers',` after death reports in `$links`. Add `relative` to its `<nav>`: the count's hidden text otherwise escapes the scrolling menu and widens the page on a phone.

`lang/bn/admin.php`: `'transfers' => 'পাতার দায়িত্ব',` in `nav`, and:

```php
    'transfers' => [
        'intro' => 'পরিবারের একজন পাতার দায়িত্ব চেয়েছেন। মালিকের উত্তর দেখুন; উত্তর না এলে ১৪ দিন অপেক্ষা করা ভালো। অনুমতি দিলে পুরোনো মালিক পরিবারের একজন হয়ে থাকবেন।',
        'empty' => 'কোনো অনুরোধ অপেক্ষায় নেই।',
        'who' => 'কে চেয়েছেন',
        'why' => 'কারণ',
        'owner' => 'মালিকের উত্তর',
        'agrees' => 'রাজি আছেন',
        'objects' => 'রাজি নন',
        'silent' => 'এখনো উত্তর দেননি',
        'no_owner' => 'মালিকের অ্যাকাউন্ট আর নেই',
        'waited' => 'অপেক্ষায়',
        'days' => ':days দিন',
        'wait_more' => 'মালিক এখনো উত্তর দেননি। ১৪ দিন পর্যন্ত অপেক্ষা করা ভালো।',
        'approve' => 'দায়িত্ব দিন',
        'approve_confirm' => 'পাতার মালিক বদলে যাবে। নিশ্চিত?',
        'decline' => 'ফিরিয়ে দিন',
        'decline_confirm' => 'অনুরোধটি ফিরিয়ে দেবেন?',
    ],
```

`lang/en/admin.php`: `'transfers' => 'Page requests',` in `nav`, and:

```php
    'transfers' => [
        'intro' => 'A family member has asked to look after a page. Read the owner\'s answer; with none, it is best to wait 14 days. If you approve, the old owner stays as a family member.',
        'empty' => 'No requests are waiting.',
        'who' => 'Asked by',
        'why' => 'Why',
        'owner' => 'Owner\'s answer',
        'agrees' => 'Agrees',
        'objects' => 'Does not agree',
        'silent' => 'No answer yet',
        'no_owner' => 'The owner\'s account is gone',
        'waited' => 'Waiting',
        'days' => ':days days',
        'wait_more' => 'The owner has not answered yet. It is best to wait up to 14 days.',
        'approve' => 'Give them the page',
        'approve_confirm' => 'The page will change owner. Sure?',
        'decline' => 'Decline',
        'decline_confirm' => 'Decline this request?',
    ],
```

- [ ] **Step 5: Member and owner screens.** New words in `lang/{bn,en}/family.php`, beside the other `ask_` ones:

| Key | bn | en |
|---|---|---|
| `ask_cause_required` | কারণ বেছে নিন। | Choose a reason. |
| `ask_you_agreed` | আপনি জানিয়েছেন, আপনি রাজি আছেন। সিদ্ধান্ত হওয়ার আগে পর্যন্ত মত বদলাতে পারবেন। | You told us you agree. You can change your mind until we decide. |
| `ask_you_objected` | আপনি জানিয়েছেন, আপনি রাজি নন। সিদ্ধান্ত হওয়ার আগে পর্যন্ত মত বদলাতে পারবেন। | You told us you do not agree. You can change your mind until we decide. |

`resources/views/family/ask.blade.php`

```blade
<x-layouts.app :title="__('family.ask_title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __('family.ask_title') }}</h1>
                <p class="leading-[1.7]">{{ $memorial->name }}</p>
            </div>
            @if ($waiting)
                <p class="glass sheet leading-[1.7]">{{ __('family.ask_waiting') }}</p>
            @else
                <form method="POST" action="{{ route('memorials.ask.store', $memorial) }}" novalidate class="glass sheet flex flex-col gap-5">
                    @csrf
                    <p class="leading-[1.7]">{{ __('family.ask_intro') }}</p>
                    <fieldset class="flex flex-col" @error('cause') aria-describedby="ask-cause-error" @enderror>
                        <legend class="text-label font-medium text-ink">{{ __('family.ask_cause') }}</legend>
                        @foreach (\App\Enums\TransferCause::cases() as $cause)
                            <label class="flex min-h-12 cursor-pointer items-center gap-3 text-ui text-ink">
                                <input type="radio" name="cause" value="{{ $cause->value }}" @checked(old('cause') === $cause->value) class="size-5 accent-sage">{{ __('family.causes.'.$cause->value) }}
                            </label>
                        @endforeach
                        @error('cause') <p id="ask-cause-error" class="text-meta text-gold">{{ $message }}</p> @enderror
                    </fieldset>
                    <div class="flex flex-col gap-2">
                        <label for="ask-reason" class="text-label font-medium text-ink">{{ __('family.ask_reason') }}</label>
                        <textarea id="ask-reason" name="reason" rows="4" maxlength="1000" class="w-full rounded-field border border-field bg-surface-raised px-3.5 py-3 text-ui leading-[1.7] text-ink"
                            @error('reason') aria-invalid="true" aria-describedby="ask-reason-error" @enderror>{{ old('reason') }}</textarea>
                        @error('reason') <p id="ask-reason-error" class="text-meta text-gold">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark">{{ __('family.ask_send') }}</button>
                </form>
            @endif
            <a href="{{ route('memorials.members', $memorial) }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('family.back') }}</a>
        </div>
    </div>
</x-layouts.app>
```

In `family/members.blade.php`, above the component:

```blade
            @if (session('status'))
                <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ session('status') }}</p>
            @endif
```

In `family-manager.blade.php`, above the leave block:

```blade
        @can('requestPage', $memorial)
            <a href="{{ route('memorials.ask', $memorial) }}" class="{{ $quiet }} self-center">{{ __('family.ask_title') }}</a>
        @endcan
```

`MyMemorialsController` (with `use App\Enums\TransferKind;`):

```php
            'requests' => MemorialTransfer::query()->live()->where('kind', TransferKind::Request)
                ->whereHas('memorial', fn ($query) => $query->whereBelongsTo($user, 'owner'))->with('memorial.members')->get(),
```

`my-memorials.blade.php`, after the offers loop:

```blade
            @foreach ($requests as $request)
                <section class="glass sheet flex flex-col gap-3" aria-labelledby="request-{{ $request->id }}">
                    <h2 id="request-{{ $request->id }}" class="font-serif text-xl font-medium text-ink">{{ $request->memorial->name }}</h2>
                    <p class="leading-[1.7]">{{ __('family.ask_owner', ['name' => $request->memorial->members->firstWhere('user_id', $request->to_user_id)?->label() ?? __('family.someone'), 'cause' => __('family.causes.'.$request->cause?->value)]) }}</p>
                    @if ($request->owner_answer)
                        <p class="text-meta text-ink">{{ __($request->owner_answer === \App\Models\MemorialTransfer::AGREES ? 'family.ask_you_agreed' : 'family.ask_you_objected') }}</p>
                    @endif
                    <form method="POST" action="{{ route('requests.answer', $request) }}" class="flex flex-wrap gap-2.5">@csrf
                        @if ($request->owner_answer !== \App\Models\MemorialTransfer::AGREES)
                            <button type="submit" name="answer" value="agrees" class="inline-flex min-h-12 grow basis-36 cursor-pointer items-center justify-center rounded-button border border-sage-mid px-4 text-ui font-medium text-sage hover:bg-sage-tint">{{ __('family.ask_agree') }}</button>
                        @endif
                        @if ($request->owner_answer !== \App\Models\MemorialTransfer::OBJECTS)
                            <button type="submit" name="answer" value="objects" class="inline-flex min-h-12 grow basis-36 cursor-pointer items-center justify-center rounded-button border border-sage-mid px-4 text-ui font-medium text-sage hover:bg-sage-tint">{{ __('family.ask_object') }}</button>
                        @endif
                    </form>
                </section>
            @endforeach
```

- [ ] **Step 6: Run the tests**

Run: `php artisan test --compact tests/Feature/PageRequestTest.php tests/Feature/HandOverTest.php tests/Feature/AdminTest.php`
Expected: PASS

- [ ] **Step 7: Check and commit**

```bash
npm run build && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse && php artisan test --compact
git add -A && git commit -m "feat: a family member can ask an admin for a page"
```

---

### Task 10: Telling people, the privacy page and a last look

**Files:**
- Create: `app/Support/FamilyInbox.php`, `app/Notifications/FamilyWaiting.php`
- Modify: `JoinController.php`, `MediaManager.php`, `StoryEditor.php`, `PageRequestController.php`, `MyMemorialsController.php`, `my-memorials.blade.php`, `lang/{bn,en}/privacy.php`, `privacy.blade.php`, `tests/Feature/PrivacyPageTest.php`, `docs/decisions.md`, `.scratch/roadmap.md`, the spec's status
- Test: `tests/Feature/FamilyInboxTest.php`

**Interfaces:**
- Produces: `FamilyInbox::waiting(Memorial $memorial): int`, `FamilyInbox::tellOwner(Memorial $memorial, bool $always = false): void`; `<x-initial :name>`.

- [ ] **Step 1: Write the failing test** `tests/Feature/FamilyInboxTest.php`

```php
<?php

use App\Enums\Audience;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Livewire\MediaManager;
use App\Livewire\StoryEditor;
use App\Models\Media;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\MemorialTransfer;
use App\Models\User;
use App\Notifications\FamilyWaiting;
use App\Support\FamilyInbox;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(fn () => Notification::fake());

function pageWithEmailOwner(bool $confirmed = true): Memorial
{
    $owner = User::factory()->create(['email' => 'owner@example.com']);
    $owner->forceFill(['email_verified_at' => $confirmed ? now() : null])->save();

    return familyPage(['owner_id' => $owner->id, 'name_bn' => 'আব্দুল মালেক', 'visibility' => 'public']);
}

it('emails the owner for the first thing waiting only', function () {
    $page = pageWithEmailOwner();
    actingAs(User::factory()->create());
    post(route('memorials.join.store', $page), ['name' => 'রিনা', 'relation' => 'বোন']);
    actingAs(memberOf($page));
    Livewire::test(StoryEditor::class, ['memorial' => $page])->set('body', 'একটি স্মৃতি')->call('save');

    Notification::assertSentToTimes($page->owner, FamilyWaiting::class, 1);
    expect(FamilyInbox::waiting($page))->toBe(2);
});

it('puts no name or content in the email', function () {
    $page = pageWithEmailOwner();
    $mail = (new FamilyWaiting)->toMail($page->owner);

    expect($mail->subject.' '.implode(' ', $mail->introLines))->not->toContain('আব্দুল মালেক')
        ->and($mail->actionUrl)->toBe(route('my.memorials'));
});

it('does not email again when a waiting story is edited, or the owner\'s own, or an unconfirmed address', function () {
    $page = pageWithEmailOwner();
    actingAs(memberOf($page));
    Livewire::test(StoryEditor::class, ['memorial' => $page])->set('body', 'এক')->call('save')->set('body', 'দুই')->call('save');
    Notification::assertSentToTimes($page->owner, FamilyWaiting::class, 1);

    actingAs($page->owner);
    Livewire::test(StoryEditor::class, ['memorial' => $page])->set('body', 'আমার')->call('save');
    Notification::assertSentToTimes($page->owner, FamilyWaiting::class, 1);

    User::query()->where('email', 'owner@example.com')->update(['email' => null]);
    $quiet = pageWithEmailOwner(confirmed: false);
    actingAs(memberOf($quiet));
    Livewire::test(StoryEditor::class, ['memorial' => $quiet])->set('body', 'এক')->call('save');
    Notification::assertNotSentTo($quiet->owner, FamilyWaiting::class);
});

it('counts what waits on my pages, for the owner alone', function () {
    $page = pageWithEmailOwner();
    MemorialMember::factory()->for($page)->pending()->create();
    Media::factory()->count(2)->for($page)->create(['audience' => Audience::Waiting]);
    Media::factory()->for($page)->create(['audience' => Audience::Family]);

    actingAs($page->owner);
    get(route('my.memorials'))->assertSee('১ জন যোগ দিতে চান')->assertSee('২টি ছবি বা স্মৃতি দেখার অপেক্ষায়');
    actingAs(memberOf($page));
    get(route('my.memorials'))->assertDontSee('দেখার অপেক্ষায়');
});

it('tells an old owner on my pages that an admin moved the page', function () {
    $page = pageWithEmailOwner();
    $old = memberOf($page);
    MemorialTransfer::factory()->for($page)->create([
        'kind' => TransferKind::Admin, 'status' => TransferStatus::Accepted, 'from_user_id' => $old->id, 'to_user_id' => $page->owner_id, 'decided_at' => now(),
    ]);
    actingAs($old);

    get(route('my.memorials'))->assertSee(__('family.moved', ['name' => 'আব্দুল মালেক']));

    $page->members()->delete();
    get(route('my.memorials'))->assertDontSee(__('family.moved', ['name' => 'আব্দুল মালেক']));
});

it('always emails the owner when a member asks for the page, whatever else waits', function () {
    $page = pageWithEmailOwner();
    MemorialMember::factory()->for($page)->pending()->create();
    actingAs(memberOf($page));

    post(route('memorials.ask.store', $page), ['cause' => 'unreachable', 'reason' => 'ফোনে পাচ্ছি না।']);
    post(route('memorials.ask.store', $page), ['cause' => 'unreachable', 'reason' => 'ফোনে পাচ্ছি না।']);

    Notification::assertSentToTimes($page->owner, FamilyWaiting::class, 1);
});

it('emails the owner for a member\'s photo, and not twice for one person asking twice', function () {
    $page = pageWithEmailOwner();
    actingAs(User::factory()->create());
    post(route('memorials.join.store', $page), ['name' => 'রিনা', 'relation' => 'বোন']);
    post(route('memorials.join.store', $page), ['name' => 'রিনা', 'relation' => 'বোন']);
    Notification::assertSentToTimes($page->owner, FamilyWaiting::class, 1);

    $page->members()->delete();
    $member = memberOf($page);
    $photo = Media::factory()->for($page)->create(['uploaded_by' => $member->id, 'audience' => Audience::Everyone]);
    actingAs($member);
    Livewire::test(MediaManager::class, ['memorial' => $page])->set("captions.{$photo->id}", 'নতুন কথা')->call('saveCaption', $photo->id);
    Notification::assertSentToTimes($page->owner, FamilyWaiting::class, 2);
});

it('emails the owner when a member\'s photo has arrived, and not for the owner\'s own', function () {
    Storage::fake('local');
    Queue::fake();
    $page = pageWithEmailOwner();
    foreach ([[$page->owner, Audience::Everyone, 0], [memberOf($page), Audience::Waiting, 1]] as [$user, $audience, $emails]) {
        $photo = Media::factory()->uploading()->for($page)->create(['uploaded_by' => $user->id, 'audience' => $audience]);
        Storage::disk('local')->put((string) $photo->upload_path, 'photo');
        actingAs($user);
        Livewire::test(MediaManager::class, ['memorial' => $page])->call('finish', $photo->id);

        Notification::assertSentToTimes($page->owner, FamilyWaiting::class, $emails);
    }
});

it('tells a member that their request was not approved, until they ask again', function () {
    $page = pageWithEmailOwner();
    $member = memberOf($page);
    $request = MemorialTransfer::factory()->request()->for($page)->create(['to_user_id' => $member->id, 'status' => TransferStatus::Declined, 'decided_at' => now()]);
    $note = __('family.ask_declined', ['name' => 'আব্দুল মালেক']);

    foreach ([$page->owner, memberOf($page)] as $other) {
        actingAs($other);
        get(route('my.memorials'))->assertDontSee($note);
    }
    actingAs($member);
    get(route('my.memorials'))->assertSee($note);

    $request->update(['decided_at' => now()->subDays(31)]);
    get(route('my.memorials'))->assertDontSee($note);

    $request->update(['decided_at' => now()]);
    MemorialTransfer::factory()->request()->for($page)->create(['to_user_id' => $member->id]);
    get(route('my.memorials'))->assertDontSee($note);
});

it('forgets an offer nobody answered, with its phone number', function () {
    $page = pageWithEmailOwner();
    $old = MemorialTransfer::factory()->for($page)->create(['to_phone' => '+8801711111111', 'created_at' => now()->subDays(31)]);
    $new = MemorialTransfer::factory()->for(familyPage())->create(['to_phone' => '+8801711111112', 'created_at' => now()->subDays(29)]);
    $request = MemorialTransfer::factory()->request()->for($page)->create(['to_user_id' => memberOf($page)->id, 'created_at' => now()->subDays(90)]);

    artisan('model:prune', ['--model' => [MemorialTransfer::class]]);

    expect(MemorialTransfer::query()->pluck('id')->sort()->values()->all())->toBe([$new->id, $request->id])
        ->and(collect(Schedule::events())->contains(fn ($event) => str_contains((string) $event->command, 'MemorialTransfer')))->toBeTrue();
});

it('shows the first letter of a name, with its signs', function (string $name, string $initial) {
    expect(trim(strip_tags(Blade::render('<x-initial :name="$name" />', ['name' => $name]))))->toBe($initial);
})->with([['নাসরিন', 'না'], ['শ্রাবণী', 'শ্রা'], ['ইমরান', 'ই'], ['Rafi', 'R'], ['', '']]);
```

- [ ] **Step 2: Run it**

Run: `php artisan test --compact tests/Feature/FamilyInboxTest.php`
Expected: FAIL, `Class "App\Notifications\FamilyWaiting" not found`

- [ ] **Step 3: Write them**

`app/Notifications/FamilyWaiting.php`

```php
<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Something from the family waits for the owner. No names and nothing of what was added. */
class FamilyWaiting extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('family.mail_waiting_subject'))
            ->greeting(__('auth.mail_greeting'))
            ->line(__('family.mail_waiting_line'))
            ->action(__('family.mail_waiting_button'), route('my.memorials'))
            ->line(__('family.mail_waiting_once'))
            ->salutation(__('auth.mail_salutation'));
    }
}
```

`app/Support/FamilyInbox.php`

```php
<?php

namespace App\Support;

use App\Enums\Audience;
use App\Enums\MediaStatus;
use App\Enums\TransferKind;
use App\Models\Memorial;
use App\Notifications\FamilyWaiting;

/** What a page's family has waiting for its owner, and the one email about it. */
class FamilyInbox
{
    public static function waiting(Memorial $memorial): int
    {
        return $memorial->members()->pending()->count()
            + $memorial->media()->where('audience', Audience::Waiting)->whereIn('status', [MediaStatus::Processing, MediaStatus::Ready])->count()
            + $memorial->stories()->where('audience', Audience::Waiting)->count()
            + $memorial->transfers()->live()->where('kind', TransferKind::Request)->whereNull('owner_answer')->count();
    }

    /**
     * Call after something new starts to wait. Only the first of a batch sends an email, except
     * when a member asks for the page itself: its owner must always hear of that ($always).
     */
    public static function tellOwner(Memorial $memorial, bool $always = false): void
    {
        $owner = $memorial->owner;
        if ($owner === null || $owner->email === null || $owner->email_verified_at === null || (! $always && self::waiting($memorial) !== 1)) {
            return;
        }

        $owner->notify((new FamilyWaiting)->locale(app()->getLocale()));
    }
}
```

- [ ] **Step 4: Call it where something starts to wait** (each with `use App\Support\FamilyInbox;`)

- `JoinController::join()`: keep the result in `$result = $join->handle(...)`, then `if ($result === JoinFamily::WAITING) { FamilyInbox::tellOwner($memorial); }`, then `return match ($result) {…}`.
- `MediaManager::finish()`: after `$media->update(['status' => MediaStatus::Processing]);` add `if ($media->audience === Audience::Waiting) { FamilyInbox::tellOwner($this->memorial()); }`. In `saveCaption()`, after the update: `if ($waits) { FamilyInbox::tellOwner($this->memorial()); }`.
- `StoryEditor::save()`: before `fill()`, `$wasWaiting = $story->exists && $story->audience === Audience::Waiting;`; after `save()`, `if (! $wasWaiting && $story->audience === Audience::Waiting) { FamilyInbox::tellOwner($memorial); }`.
- `PageRequestController::store()`: `if ($sent) { FamilyInbox::tellOwner($memorial, always: true); }` before the redirect.

A person who asks twice while waiting returns `WAITING` again. If theirs is the only thing waiting, that would send a second email, so in `JoinController::join()` first check `$isNew = ! $memorial->members()->pending()->where('user_id', $user->id)->exists();` and send only when `$isNew` too.

- [ ] **Step 5: My pages.** `MyMemorialsController`: change `withCount` to

```php
            ->withCount([
                'messages as pending_messages_count' => fn ($query) => $query->whereNull('approved_at'),
                'members as pending_members_count' => fn ($query) => $query->where('status', MemberStatus::Pending),
                'media as waiting_media_count' => fn ($query) => $query->where('audience', Audience::Waiting)->where('status', MediaStatus::Ready),
                'stories as waiting_stories_count' => fn ($query) => $query->where('audience', Audience::Waiting),
            ])
```

and add to the view data:

```php
            // An admin moved a page of theirs in the last 30 days: said here too, for those without an email.
            'moved' => MemorialTransfer::query()->whereIn('kind', [TransferKind::Admin, TransferKind::Request])
                ->where('status', TransferStatus::Accepted)->where('from_user_id', $user->id)->whereNotNull('to_user_id')
                ->where('decided_at', '>', now()->subDays(30))->whereHas('memorial', $stillInFamily)->with('memorial')->get(),
            // Their request for a page was not approved, and they have not asked again.
            'declined' => MemorialTransfer::query()->where('kind', TransferKind::Request)
                ->where('status', TransferStatus::Declined)->where('to_user_id', $user->id)
                ->where('decided_at', '>', now()->subDays(30))->whereHas('memorial', $stillInFamily)
                ->whereDoesntHave('memorial.transfers', fn ($query) => $query->live()->where('kind', TransferKind::Request)->where('to_user_id', $user->id))
                ->with('memorial')->latest('id')->get()->unique('memorial_id'),
```

`my-memorials.blade.php`, after the status line:

```blade
            @foreach ($moved as $change)
                <p class="rounded-card bg-sage-tint p-4 leading-[1.7]">{{ __('family.moved', ['name' => $change->memorial->name]) }}</p>
            @endforeach
```

then the same loop over `$declined` with `family.ask_declined`: bn `আপনি :name-এর পাতার দায়িত্ব চেয়েছিলেন। আমরা যাচাই করেছি, এখন দায়িত্ব বদলানো হচ্ছে না।`, en `You asked to look after the page of :name. We have checked, and it will not change hands for now.` Before `return view`:

```php
        $stillInFamily = fn ($query) => $query->whereHas('members', fn ($member) => $member->active()->whereBelongsTo($user));
```

and after the waiting-messages link:

```blade
                                    @if ($memorial->pending_members_count > 0)
                                        <a href="{{ route('memorials.members', $memorial) }}" class="font-medium text-gold underline underline-offset-4">@digits(trans_choice('family.waiting_people', $memorial->pending_members_count, ['count' => $memorial->pending_members_count]))</a>
                                    @endif
                                    @if (($items = $memorial->waiting_media_count + $memorial->waiting_stories_count) > 0)
                                        <a href="{{ route('memorials.approve', $memorial) }}" class="font-medium text-gold underline underline-offset-4">@digits(trans_choice('family.waiting_items', $items, ['count' => $items]))</a>
                                    @endif
```

- [ ] **Step 5b: An unanswered offer is forgotten.** `MemorialTransfer` uses `Prunable`; add it to the daily `model:prune` in `routes/console.php`.

```php
    /**
     * An offer nobody answered goes with the number typed for it.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('kind', TransferKind::Owner)->where('status', TransferStatus::Pending)
            ->where('created_at', '<=', now()->subDays(self::OFFER_DAYS));
    }
```

- [ ] **Step 5c: The look held back from earlier tasks.** `resources/views/components/initial.blade.php`, used in the member lists and the hand-over choices; on "আমার পাতা", what waits for an answer comes above the new-page button; on a memorial, "আমি এই পরিবারের একজন" goes below the share buttons.

```blade
@props(['name'])
{{-- The first letter with its signs and joined letters: না, শ্রা. --}}
@php(preg_match('/^\p{L}(?:\x{09CD}\p{L})*\p{M}*/u', $name, $letter))
<span aria-hidden="true" class="inline-flex size-11 shrink-0 items-center justify-center rounded-full border border-sage-mid bg-sage-tint font-serif text-lg text-ink">{{ $letter[0] ?? '' }}</span>
```

- [ ] **Step 6: Privacy page.** Set `$updated = Carbon::parse('<the day this is built>');` in `privacy.blade.php` and the same date in both assertions of `PrivacyPageTest`. Add to "আমরা কী রাখি" / "What we keep":

```php
                '**পরিবারে যোগ দিলে:** আপনার দেওয়া নাম আর সম্পর্ক। যোগ দেওয়ার অনুরোধের সময় পরিবার আপনার ফোনের শেষ তিনটি সংখ্যাও দেখে।',
                '**পাতার দায়িত্ব বদলালে:** কে কাকে, কবে, কেন দিলেন, তার হিসাব। কাউকে দিতে তাঁর মোবাইল নম্বর লিখলে, তিনি উত্তর দিলে বা ৩০ দিন পেরোলে নম্বরটি মুছে যায়।',
```

```php
                '**When you join a family page:** the name and relation you give. While you are asking to join, the family also sees the last three digits of your phone.',
                '**When a page changes hands:** who gave it to whom, when and why. If you type someone\'s phone number to offer them a page, it is deleted once they answer or after 30 days.',
```

and to "কে কী দেখে" / "Who sees what":

```php
                'পরিবারের যাঁরা যোগ দিয়েছেন, তাঁরা একে অন্যের নাম, সম্পর্ক আর কে কোন ছবি দিয়েছেন দেখেন। বাইরের মানুষ দেখেন শুধু যা পাতার দায়িত্বে থাকা মানুষটি সবার জন্য খুলে দিয়েছেন। স্মৃতির নিচে আপনার নাম থাকে শুধু আপনি টিক দিলে।',
```

```php
                'Family members who have joined see each other\'s names and relations, and who added each photo. Others see only what the person who looks after the page has opened to everyone. Your name is shown under your memory only if you tick it.',
```

To "ঠিক করা ও মুছে ফেলা" / "Correcting and deleting":

```php
                'পরিবার থেকে যেকোনো সময় বেরিয়ে যেতে পারেন; আপনার দেওয়া ছবি ও স্মৃতি রেখে যাবেন না সরিয়ে নেবেন, তা আপনি ঠিক করবেন।',
```

```php
                'You can leave a family page at any time, and choose whether your photos and memory stay or go.',
```

- [ ] **Step 7: Update the notes.** Set the spec's status to built, with the date. In `docs/decisions.md`, add to the 2026-12-23 family section: `- Family members are built: joining, shared photos and stories, handing over a page.` In `.scratch/roadmap.md`, set item 9 to `done` with the date, and add `Owner puts photos in order` with `Status: needs-triage`.

- [ ] **Step 8: Look at it.** With `npm run build` done, open each new page at `http://otitbd.test` at 390px and 1440px, in dawn, day, dusk and night, signed in as an owner, a member and a stranger. Compare with `design/family-members/`. Check: nothing touches the hills, focus is visible, no text is cut, Bengali numerals everywhere. Use the throwaway test database, never the local one.

- [ ] **Step 9: Run everything and commit**

```bash
npm run build && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse && php artisan test --compact
git add -A && git commit -m "feat: tell owners what waits, and say on the privacy page what a family sees"
```

Expected: every test passes, phpstan 0 errors. Do not push.
