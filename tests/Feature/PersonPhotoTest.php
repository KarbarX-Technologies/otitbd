<?php

use App\Actions\RemovePerson;
use App\Enums\LinkType;
use App\Enums\MediaStatus;
use App\Enums\MemberStatus;
use App\Jobs\ProcessPersonPhoto;
use App\Livewire\PersonPhotoForm;
use App\Models\Media;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\PersonPhoto;
use App\Models\User;
use App\Support\FamilyTree;
use App\Support\MediaLimits;
use App\Support\MediaStore;
use App\Support\StorageCost;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

beforeEach(function () {
    config()->set('features.family_tree', true);
    foreach (['local', 'public'] as $name) {
        Storage::fake($name)->buildTemporaryUploadUrlsUsing(fn (string $path): array => ['url' => 'https://upload.test/'.$path, 'headers' => []]);
    }
});

/**
 * A public page whose person has a living child.
 *
 * @param  array<string, mixed>  $attributes
 */
function livingOn(Memorial $page, array $attributes = []): Person
{
    $child = relativeOn($page, $attributes + ['is_living' => true, 'name_bn' => 'নমুনা সন্তান']);
    linkUp(LinkType::ParentOf, Person::ofPage($page), $child);

    return $child;
}

function openPage(): Memorial
{
    return Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
}

/** A ready photo with its file in place. */
function photoFor(Person $person): PersonPhoto
{
    $photo = PersonPhoto::factory()->for($person)->create();
    Storage::disk('public')->put((string) $photo->path, 'photo');

    return $photo;
}

/** An upload the browser has sent, holding these bytes. */
function sentPhoto(Person $person, string $bytes, MediaStatus $status = MediaStatus::Uploading): PersonPhoto
{
    $photo = PersonPhoto::factory()->uploading()->for($person)->create(['status' => $status]);
    Storage::disk('local')->put((string) $photo->upload_path, $bytes);

    return $photo;
}

/**
 * Someone living, and the form as the page's owner has it open.
 *
 * @return array{Person, PersonPhotoForm}
 */
function ownersForm(): array
{
    $page = openPage();
    $person = livingOn($page);
    actingAs($page->owner ?? throw new RuntimeException('no owner'));
    $form = new PersonPhotoForm;
    $form->mount($person);

    return [$person, $form];
}

function plainJpeg(): string
{
    ob_start();
    imagejpeg(imagecreatetruecolor(1000, 800));

    return (string) ob_get_clean();
}

describe('who sees it', function () {
    it('is the owner and the joined members of the page they were added from, on every tree page', function () {
        $page = openPage();
        $person = livingOn($page);
        $src = 'src="'.photoFor($person)->url().'"';

        foreach ([$page->owner, memberOf($page)] as $user) {
            actingAs($user ?? throw new RuntimeException('no owner'));
            foreach (['memorials.family', 'memorials.family.tree', 'memorials.family.both'] as $route) {
                get(route($route, $page))->assertOk()->assertSee($src, false);
            }
            get(route('people.show', $person))->assertOk()->assertSee($src, false);
        }
    });

    it('is never a guest, a stranger, an admin, someone still waiting to join, or a visitor of the page', function () {
        $page = openPage();
        $person = livingOn($page);
        $name = basename((string) photoFor($person)->path);
        // Someone a guest may see, so that the tree opens for everyone.
        linkUp(LinkType::ParentOf, relativeOn($page), Person::ofPage($page));
        $waiting = memberOf($page, ['status' => MemberStatus::Pending]);

        foreach ([null, User::factory()->create(), User::factory()->create(['is_admin' => true]), $waiting] as $user) {
            if ($user !== null) {
                actingAs($user);
            }
            foreach (['memorials.show', 'memorials.family', 'memorials.family.tree', 'memorials.family.both'] as $route) {
                get(route($route, $page))->assertOk()->assertDontSee($name, false);
            }
            expect(FamilyTree::open($page, $user)->photoOf($person))->toBeNull();
        }
    });

    it('is not the family of a page that is only linked to it', function () {
        [$page, $other] = [openPage(), openPage()];
        $person = livingOn($page);
        photoFor($person);
        linkUp(LinkType::ParentOf, Person::ofPage($other), $person);

        expect(FamilyTree::open($other, $other->owner)->photoOf($person))->toBeNull();
    });

    it('stays with the family after they pass away, and the portrait of their page comes first', function () {
        $page = openPage();
        $person = livingOn($page);
        $photo = photoFor($person);
        $person->update(['is_living' => false]);

        expect(FamilyTree::open($page, $page->owner)->photoOf($person->refresh()))->toBe($photo->url())
            ->and(FamilyTree::open($page, null)->photoOf($person))->toBeNull();

        $own = openPage();
        $portrait = Media::factory()->create(['memorial_id' => $own->id]);
        $person->update(['memorial_id' => $own->id]);
        expect(FamilyTree::open($page, $page->owner)->photoOf($person->refresh()))->toBe($portrait->thumbUrl());
    });
});

describe('who may change it', function () {
    it('is the owner, whoever added them, and the person themselves', function () {
        $page = openPage();
        $adder = memberOf($page);
        $self = User::factory()->create();
        $person = livingOn($page, ['added_by' => $adder->id, 'user_id' => $self->id]);

        foreach ([$page->owner, $adder, $self] as $user) {
            actingAs($user ?? throw new RuntimeException('no owner'));
            Livewire::test(PersonPhotoForm::class, ['person' => $person])->assertOk();
        }
    });

    it('is nobody else', function () {
        $page = openPage();
        $person = livingOn($page);
        foreach ([memberOf($page), User::factory()->create(), User::factory()->create(['is_admin' => true])] as $user) {
            actingAs($user);
            Livewire::test(PersonPhotoForm::class, ['person' => $person])->assertForbidden();
        }
    });

    it('is checked again on every call', function () {
        $page = openPage();
        $member = memberOf($page);
        $person = livingOn($page, ['added_by' => $member->id]);
        $photo = photoFor($person);
        actingAs($member);
        $form = Livewire::test(PersonPhotoForm::class, ['person' => $person]);
        $page->members()->delete();

        $form->call('remove', $photo->id)->assertForbidden();
        expect($photo->fresh())->not->toBeNull();
    });

    it('takes no new photo of someone who has passed away, but an old one can still be removed', function () {
        $page = openPage();
        $person = livingOn($page);
        $photo = photoFor($person);
        $person->update(['is_living' => false]);
        actingAs($page->owner ?? throw new RuntimeException('no owner'));

        Livewire::test(PersonPhotoForm::class, ['person' => $person])->call('start', 'photo', 1000, 'image/jpeg')->assertForbidden();
        Livewire::test(PersonPhotoForm::class, ['person' => $person])->call('remove', $photo->id);
        expect(PersonPhoto::query()->count())->toBe(0);
        Storage::disk('public')->assertMissing((string) $photo->path);
    });

    it('never touches the photo of someone else', function () {
        $page = openPage();
        $other = photoFor(livingOn(openPage()));
        actingAs($page->owner ?? throw new RuntimeException('no owner'));

        Livewire::test(PersonPhotoForm::class, ['person' => livingOn($page)])->call('remove', $other->id)->call('finish', $other->id);
        expect($other->fresh()?->status)->toBe(MediaStatus::Ready);
    });
});

describe('sending one', function () {
    it('gives an address, and refuses what is not a photo or is too big', function () {
        [$person, $form] = ownersForm();
        MediaLimits::save(['photo_max_mb' => 1]);

        expect($form->start('photo', 1000, 'image/jpeg')['url'] ?? '')->toStartWith('https://upload.test/uploads/people/')
            ->and($form->start('video', 1000, 'video/mp4'))->toBe(['error' => __('media.bad_type')])
            ->and($form->start('photo', 1000, 'application/pdf'))->toHaveKey('error')
            ->and($form->start('photo', 1024 * 1024 + 1, 'image/jpeg'))->toHaveKey('error')
            ->and(PersonPhoto::query()->count())->toBe(1);
    });

    it('stops after many in an hour', function () {
        [$person, $form] = ownersForm();
        foreach (range(1, PersonPhotoForm::PER_HOUR) as $i) {
            expect($form->start('photo', 1000, 'image/jpeg'))->toHaveKey('url');
        }
        expect($form->start('photo', 1000, 'image/jpeg'))->toBe(['error' => __('tree.photo_wait')]);
    });

    it('makes one small WebP, removes the upload and puts it in place of the old one', function () {
        [$person, $form] = ownersForm();
        $old = photoFor($person);
        $new = sentPhoto($person, plainJpeg());
        $form->finish($new->id);

        $new->refresh();
        expect($new->status)->toBe(MediaStatus::Ready)
            ->and($old->fresh())->toBeNull()
            ->and($person->refresh()->photo?->id)->toBe($new->id);
        $size = getimagesizefromstring((string) Storage::disk('public')->get((string) $new->path));
        expect($size)->toMatchArray([0 => 480, 1 => 384, 'mime' => 'image/webp']);
        expect(Storage::disk('public')->allFiles())->toBe([$new->path])
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('keeps the old one when the new file cannot be used', function (string $bytes, string $error) {
        [$person, $form] = ownersForm();
        MediaLimits::save(['photo_max_mb' => 1]);
        $old = photoFor($person);
        $new = sentPhoto($person, $bytes);
        $form->finish($new->id);

        expect($new->fresh()?->error)->toBe($error)
            ->and($person->refresh()->photo?->id)->toBe($old->id)
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    })->with([
        'not a photo' => ['words', Media::ERROR_UNREADABLE],
        'too big' => [str_repeat('x', 1024 * 1024 + 1), Media::ERROR_TOO_BIG],
    ]);

    it('leaves no file when the photo was removed while it was being made', function () {
        [$person, $form] = ownersForm();
        Queue::fake();
        $new = sentPhoto($person, plainJpeg());
        $form->finish($new->id);
        Queue::assertPushed(ProcessPersonPhoto::class);
        PersonPhoto::query()->findOrFail($new->id)->delete();
        (new ProcessPersonPhoto($new->id))->handle();

        expect([...Storage::disk('public')->allFiles(), ...Storage::disk('local')->allFiles()])->toBe([]);
    });
});

describe('when it goes', function () {
    it('goes with its file when they leave the tree', function () {
        $page = openPage();
        $photo = photoFor($person = livingOn($page));
        app(RemovePerson::class)->handle($person);

        expect(PersonPhoto::query()->count())->toBe(0);
        Storage::disk('public')->assertMissing((string) $photo->path);
    });

    it('goes when their entry moves to their own page', function () {
        $page = openPage();
        $photo = photoFor($person = livingOn($page, ['memorial_id' => openPage()->id]));
        app(RemovePerson::class)->handle($person);

        expect($person->fresh())->not->toBeNull()->and($photo->fresh())->toBeNull();
        Storage::disk('public')->assertMissing((string) $photo->path);
    });

    it('goes when the page they were added from is deleted, also of someone with a page of their own', function () {
        $page = openPage();
        photoFor(livingOn($page));
        photoFor(livingOn($page, ['memorial_id' => openPage()->id]));
        $page->delete();

        expect(PersonPhoto::query()->count())->toBe(0)->and(Storage::disk('public')->allFiles())->toBe([]);
    });

    it('goes when a page\'s own entry gives way to one in another tree', function () {
        $page = openPage();
        $owner = $page->owner ?? throw new RuntimeException('no owner');
        $own = Memorial::factory()->create(['owner_id' => $owner->id]);
        photoFor(Person::ofPage($own));
        $entry = relativeOn($page);
        actingAs($owner);
        post(route('people.connect', $entry), ['page' => $own->slug])->assertRedirect();

        expect($entry->fresh()?->memorial_id)->toBe($own->id)->and(Storage::disk('public')->allFiles())->toBe([]);
    });

    it('is forgotten when it was never finished', function () {
        $person = livingOn(openPage());
        $kept = photoFor($person);
        sentPhoto($person, 'x');
        travel(2)->days();
        artisan('model:prune', ['--model' => [PersonPhoto::class]]);

        expect(PersonPhoto::query()->pluck('id')->all())->toBe([$kept->id])->and(Storage::disk('local')->allFiles())->toBe([]);
    });
});

it('counts in the public cost of storage', function () {
    Media::factory()->create(['disk' => MediaStore::R2, 'size_bytes' => 1000]);
    PersonPhoto::factory()->create(['disk' => MediaStore::R2, 'size_bytes' => 30]);
    PersonPhoto::factory()->create(['disk' => MediaStore::LOCAL, 'size_bytes' => 500]);

    expect(StorageCost::mediaBytes())->toBe(1030);
});
