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
