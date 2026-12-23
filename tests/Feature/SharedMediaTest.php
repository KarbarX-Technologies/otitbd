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
