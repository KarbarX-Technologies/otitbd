<?php

use App\Actions\LeaveFamily;
use App\Actions\RemovePerson;
use App\Enums\DatePrecision;
use App\Enums\LinkType;
use App\Enums\MediaStatus;
use App\Enums\MemberStatus;
use App\Enums\Visibility;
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
use Illuminate\Auth\Access\AuthorizationException;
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
function sentPhoto(Person $person, string $bytes, MediaStatus $status = MediaStatus::Uploading, ?User $by = null): PersonPhoto
{
    $photo = PersonPhoto::factory()->uploading()->for($person)->create(['status' => $status, 'uploaded_by' => $by?->id]);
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

/**
 * A public page, its person's father who has died and is only a name, and a joined member.
 *
 * @return array{Memorial, Person, User}
 */
function nameOnly(): array
{
    $page = openPage();
    $person = relativeOn($page, ['name_bn' => 'নমুনা দাদা', 'name_en' => 'Sample Grandfather', 'birth_year' => 1920, 'birth_about' => true, 'death_year' => 1990]);
    linkUp(LinkType::ParentOf, $person, Person::ofPage($page));

    return [$page, $person, memberOf($page)];
}

function startPageFor(Person $person, User $sender): void
{
    (new ProcessPersonPhoto(sentPhoto($person, plainJpeg(), MediaStatus::Processing, $sender)->id, startsPage: true))->handle();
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

    it('takes no new photo of someone who has passed away and has a page, but an old one can still be removed', function () {
        $page = openPage();
        $person = livingOn($page);
        $photo = photoFor($person);
        $person->update(['is_living' => false, 'memorial_id' => familyPage()->id]);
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

    it('goes when whoever gave it leaves the family and takes their photos along, but not otherwise', function () {
        $page = openPage();
        $person = livingOn($page);
        foreach ([[false, 1], [true, 0]] as [$takeAway, $left]) {
            PersonPhoto::query()->delete();
            $user = memberOf($page);
            photoFor($person)->update(['uploaded_by' => $user->id]);
            app(LeaveFamily::class)->handle($page->members()->where('user_id', $user->id)->firstOrFail(), $takeAway);
            expect(PersonPhoto::query()->count())->toBe($left);
        }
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

describe('of someone who has died and has only a name', function () {
    it('starts one family-only page from their name and years, with the photo as its portrait', function () {
        [$page, $person, $member] = nameOnly();
        actingAs($member);
        $form = Livewire::test(PersonPhotoForm::class, ['person' => $person])->assertSee(__('tree.photo_page_warning'));
        $form->call('finish', sentPhoto($person, plainJpeg(), by: $member)->id)->assertRedirect(route('people.show', $person));

        $own = $person->refresh()->memorial ?? throw new RuntimeException('no page');
        expect($own->only(['owner_id', 'name_bn', 'name_en', 'birth_year', 'birth_precision', 'death_year', 'death_precision', 'visibility', 'is_living', 'show_on_anniversary']))->toBe([
            'owner_id' => $member->id, 'name_bn' => 'নমুনা দাদা', 'name_en' => 'Sample Grandfather',
            'birth_year' => 1920, 'birth_precision' => DatePrecision::About, 'death_year' => 1990, 'death_precision' => DatePrecision::Year,
            'visibility' => Visibility::Family, 'is_living' => false, 'show_on_anniversary' => false,
        ])
            ->and($own->portrait?->width)->toBe(1000)
            ->and($own->media()->count())->toBe(1)
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('shows that photo to the family of the tree, but not the page or its later photos', function () {
        [$page, $person, $member] = nameOnly();
        startPageFor($person, $member);
        $own = $person->refresh()->memorial ?? throw new RuntimeException('no page');
        $own->media()->get()->each->delete();
        Media::factory()->create(['memorial_id' => $own->id]);
        $tree = FamilyTree::open($page, $page->owner);

        $photo = $person->photo ?? throw new RuntimeException('no photo');
        expect($tree->photoOf($person))->toBe($photo->url())
            ->and($tree->pageUrl($person))->toBeNull();
        actingAs($page->owner ?? throw new RuntimeException('no owner'));
        expect(get(route('memorials.show', $own))->isOk())->toBeFalse();
    });

    it('hides them from guests, and relatives reached only through them', function () {
        [$page, $person, $member] = nameOnly();
        linkUp(LinkType::ParentOf, $beyond = relativeOn($page), $person);
        expect(FamilyTree::open($page, null)->people->keys()->all())->toContain($person->id, $beyond->id);
        startPageFor($person, $member);

        $guest = FamilyTree::open($page, null);
        expect($guest->people->only([$person->id, $beyond->id])->all())->toBe([])
            ->and($guest->photoOf($person->refresh()))->toBeNull();
    });

    it('starts no page when the photo cannot be used', function (string $bytes, string $error) {
        [, $person, $member] = nameOnly();
        MediaLimits::save(['photo_max_mb' => 1]);
        actingAs($member);
        $photo = sentPhoto($person, $bytes, by: $member);
        Livewire::test(PersonPhotoForm::class, ['person' => $person])->call('finish', $photo->id)
            ->assertNoRedirect()->assertSee(__('media.error.'.$error));

        expect($photo->fresh()?->error)->toBe($error)
            ->and($person->refresh()->memorial_id)->toBeNull()
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    })->with([
        'not a photo' => ['words', Media::ERROR_UNREADABLE],
        'too big' => [str_repeat('x', 1024 * 1024 + 1), Media::ERROR_TOO_BIG],
        'never arrived' => ['', Media::ERROR_MISSING],
    ]);

    it('starts one page when two photos come together, and leaves nothing of the second', function () {
        [$page, $person, $member] = nameOnly();
        $first = sentPhoto($person, plainJpeg(), MediaStatus::Processing, $member);
        $second = sentPhoto($person, plainJpeg(), MediaStatus::Processing, $page->owner);
        $pages = Memorial::query()->count();
        foreach ([$first, $second] as $photo) {
            (new ProcessPersonPhoto($photo->id, startsPage: true))->handle();
        }

        expect(Memorial::query()->count())->toBe($pages + 1)
            ->and($person->refresh()->memorial?->owner_id)->toBe($member->id)
            ->and($person->photo?->id)->toBe($first->id)
            ->and($second->fresh())->toBeNull()
            ->and(Storage::disk('local')->allFiles())->toBe([])
            ->and(Storage::disk('public')->allFiles())->toHaveCount(3);
    });

    it('starts no page when they turn out to be living, or the sender has left the family', function (Closure $change) {
        [$page, $person, $member] = nameOnly();
        $photo = sentPhoto($person, plainJpeg(), MediaStatus::Processing, $member);
        $change($page, $person);
        (new ProcessPersonPhoto($photo->id, startsPage: true))->handle();

        expect($person->refresh()->memorial_id)->toBeNull()
            ->and([...Storage::disk('public')->allFiles(), ...Storage::disk('local')->allFiles()])->toBe([]);
    })->with([
        'living' => [fn (Memorial $page, Person $person) => $person->update(['is_living' => true])],
        'left' => [fn (Memorial $page, Person $person) => $page->members()->delete()],
    ]);

    it('never starts a page from a screen that did not say so', function () {
        [$person, $form] = ownersForm();
        $person->update(['is_living' => false]);

        expect(fn () => $form->start('photo', 1000, 'image/jpeg'))->toThrow(AuthorizationException::class);
    });

    it('is only for the family of the tree', function () {
        [$page, $person] = nameOnly();
        foreach ([User::factory()->create(), User::factory()->create(['is_admin' => true]), memberOf($page, ['status' => MemberStatus::Pending])] as $user) {
            actingAs($user);
            Livewire::test(PersonPhotoForm::class, ['person' => $person])->assertForbidden();
        }
    });

    it('lets a member take back only their own unfinished upload', function () {
        [$page, $person, $member] = nameOnly();
        $own = sentPhoto($person, 'x', by: $member);
        $other = sentPhoto($person, 'x', by: $page->owner);
        actingAs($member);

        Livewire::test(PersonPhotoForm::class, ['person' => $person])->call('remove', $own->id)->assertOk();
        Livewire::test(PersonPhotoForm::class, ['person' => $person])->call('remove', $other->id)->assertForbidden();
        expect($own->fresh())->toBeNull()->and($other->fresh())->not->toBeNull();
    });

    it('can be taken out of the tree by whoever looks after the new page, and goes with that page', function () {
        [, $person, $member] = nameOnly();
        startPageFor($person, $member);
        actingAs($member);
        get(route('people.show', $person))->assertOk()->assertSee(__('tree.photo_remove'));
        Livewire::test(PersonPhotoForm::class, ['person' => $person->refresh()])->call('remove', $person->photo?->id);
        expect(PersonPhoto::query()->count())->toBe(0);

        [, $another, $member] = nameOnly();
        startPageFor($another, $member);
        $person->memorial?->delete();
        $another->refresh()->memorial?->delete();
        expect(Storage::disk('public')->allFiles())->toBe([])->and($another->fresh()?->memorial_id)->toBeNull();
    });
});

it('counts in the public cost of storage', function () {
    Media::factory()->create(['disk' => MediaStore::R2, 'size_bytes' => 1000]);
    PersonPhoto::factory()->create(['disk' => MediaStore::R2, 'size_bytes' => 30]);
    PersonPhoto::factory()->create(['disk' => MediaStore::LOCAL, 'size_bytes' => 500]);

    expect(StorageCost::mediaBytes())->toBe(1030);
});
