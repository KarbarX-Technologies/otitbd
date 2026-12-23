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
