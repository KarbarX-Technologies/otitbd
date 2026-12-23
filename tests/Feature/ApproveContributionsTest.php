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
