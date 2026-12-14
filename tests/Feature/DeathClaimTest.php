<?php

use App\Enums\DeathReportStatus;
use App\Livewire\Admin\DeathReportQueue;
use App\Livewire\ClaimForm;
use App\Models\DeathReport;
use App\Models\DeathReportFile;
use App\Models\Memorial;
use App\Models\MemorialHeir;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\travel;

beforeEach(function () {
    $disk = Storage::fake('local');
    $disk->buildTemporaryUploadUrlsUsing(fn (string $path): array => ['url' => 'https://upload.test/'.$path, 'headers' => []]);
    $disk->buildTemporaryUrlsUsing(fn (string $path): string => 'https://files.test/'.$path.'?expires=soon');
});

/** A living person with their own page, signed up with this phone. */
function livingWithOwnPage(string $phone = '+8801711111111'): Memorial
{
    $subject = User::factory()->create(['phone' => $phone, 'phone_verified_at' => now()]);

    return Memorial::factory()->living()->familyOnly()->create([
        'name_bn' => 'নিজাম উদ্দিন', 'owner_id' => $subject->id, 'subject_user_id' => $subject->id,
    ]);
}

function claimant(bool $verified = true): User
{
    return User::factory()->create(['phone' => '+8801812345678', 'phone_verified_at' => $verified ? now() : null]);
}

/**
 * Fill in and send the claim form; returns the test.
 *
 * @return Testable<ClaimForm>
 */
function sendClaim(string $phone = '01711111111'): Testable
{
    return Livewire::test(ClaimForm::class)
        ->set('personName', 'নিজাম উদ্দিন')->set('personPhone', $phone)->set('relation', 'ভাগ্নে')
        ->set('deathPrecision', 'year')->set('deathValue', '2026')
        ->call('submitClaim');
}

describe('the claimant', function () {
    it('sends a claim; the answer is the same whether or not a page matches', function () {
        livingWithOwnPage();
        actingAs(claimant());

        $matching = sendClaim('01711111111')->assertHasNoErrors()->call('done');
        $nobody = sendClaim('01911111111')->assertHasNoErrors()->call('done');

        $matching->assertRedirect(route('my.heir'));
        $nobody->assertRedirect(route('my.heir'));
        expect(DeathReport::query()->where('is_claim', true)->whereNull('memorial_id')->count())->toBe(2);
        get(route('my.heir'))->assertSee(__('heirs.claim.sent'))->assertDontSee('নিজাম উদ্দিন</a>', false);
    });

    it('stores what was given; nothing on any page changes', function () {
        $memorial = livingWithOwnPage();
        actingAs($user = claimant());

        sendClaim()->assertHasNoErrors();

        $claim = DeathReport::sole();
        expect($claim->only(['is_claim', 'claimed_name', 'claimed_phone', 'relation', 'reporter_id', 'memorial_id']))
            ->toBe(['is_claim' => true, 'claimed_name' => 'নিজাম উদ্দিন', 'claimed_phone' => '+8801711111111', 'relation' => 'ভাগ্নে', 'reporter_id' => $user->id, 'memorial_id' => null])
            ->and($claim->status)->toBe(DeathReportStatus::Pending);
        expect($memorial->fresh()?->is_living)->toBeTrue();
    });

    it('needs a confirmed phone', function () {
        actingAs(claimant(verified: false));

        get(route('my.heir'))->assertSee(__('heirs.claim.need_phone'));
        sendClaim()->assertForbidden();
        expect(DeathReport::query()->count())->toBe(0);
    });

    it('refuses a bad number, their own number, and more than three waiting', function () {
        actingAs(claimant());

        sendClaim('12345')->assertHasErrors('personPhone');
        sendClaim('01812345678')->assertHasErrors('personPhone');
        foreach (['01711111111', '01711111112', '01711111113'] as $phone) {
            sendClaim($phone)->assertHasNoErrors();
        }
        sendClaim('01711111114')->assertHasErrors('personName');

        expect(DeathReport::query()->count())->toBe(3);
    });

    it('sends files straight to private storage, checked once there', function () {
        actingAs(claimant());
        $form = sendClaim();

        $start = $form->instance()->startFile('সনদ.pdf', 2000, 'application/pdf');
        expect($start['url'])->toStartWith('https://upload.test/claims/');
        $file = DeathReportFile::sole();
        Storage::disk('local')->put($file->path, str_repeat('x', 2000));
        $form->instance()->finishFile($file->id);

        expect($file->fresh()?->uploaded_at)->not->toBeNull()
            ->and($file->fresh()?->size_bytes)->toBe(2000)
            ->and($file->fresh()?->name)->toBe('সনদ.pdf');
    });

    it('refuses other types, big files, a sixth file, and a file never sent', function () {
        actingAs(claimant());
        $form = sendClaim();

        expect($form->instance()->startFile('a.exe', 10, 'application/x-msdownload'))->toHaveKey('error');
        expect($form->instance()->startFile('a.pdf', 11 * 1024 * 1024, 'application/pdf'))->toHaveKey('error');
        foreach (range(1, 5) as $i) {
            $form->instance()->startFile("$i.jpg", 10, 'image/jpeg');
        }
        expect($form->instance()->startFile('6.jpg', 10, 'image/jpeg'))->toHaveKey('error');

        $missing = DeathReportFile::query()->first();
        $form->instance()->finishFile((int) $missing?->id);
        expect(DeathReportFile::query()->count())->toBe(4);
    });

    it('cannot add files to a claim that is not theirs or is over an hour old', function () {
        actingAs(claimant());
        $form = sendClaim();
        travel(61)->minutes();

        expect($form->instance()->startFile('a.pdf', 10, 'application/pdf'))->toHaveKey('error');
        expect(fn () => Livewire::test(ClaimForm::class)->set('claimId', DeathReport::sole()->id))->toThrow(Exception::class);
        expect(DeathReportFile::query()->count())->toBe(0);
    });
});

describe('the admin', function () {
    it('sees the claim, the page matched by phone, and the files by a short link', function () {
        livingWithOwnPage();
        actingAs(claimant());
        sendClaim();
        $claim = DeathReport::sole();
        $file = $claim->files()->create(['disk' => 'local', 'path' => 'claims/1/abc', 'name' => 'সনদ.pdf', 'mime' => 'application/pdf', 'uploaded_at' => now()]);
        $unfinished = $claim->files()->create(['disk' => 'local', 'path' => 'claims/1/def', 'name' => 'অর্ধেক.pdf', 'mime' => 'application/pdf']);
        actingAs(User::factory()->create(['is_admin' => true]));

        get(route('admin.death-reports'))->assertOk()
            ->assertSee(__('admin.death_reports.claim_badge'))->assertSee('০১৭১১১১১১১১')->assertSee('ভাগ্নে')
            ->assertSee(__('admin.death_reports.suggested'))->assertSee('নিজাম উদ্দিন')
            ->assertSee('সনদ.pdf')->assertDontSee('অর্ধেক.pdf');

        get(route('admin.death-reports.file', $file))->assertRedirect('https://files.test/claims/1/abc?expires=soon');
        get(route('admin.death-reports.file', $unfinished))->assertNotFound();
    });

    it('keeps the files from anyone but admins', function () {
        $file = DeathReport::factory()->create(['is_claim' => true])
            ->files()->create(['disk' => 'local', 'path' => 'claims/1/abc', 'name' => 'a.pdf', 'mime' => 'application/pdf', 'uploaded_at' => now()]);

        get(route('admin.death-reports.file', $file))->assertRedirect(route('login'));
        actingAs(User::factory()->create());
        get(route('admin.death-reports.file', $file))->assertForbidden();
    });

    it('approves a claim on the suggested page: memorial, owned by the claimant, heirs gone', function () {
        $memorial = livingWithOwnPage();
        MemorialHeir::factory()->for($memorial)->create();
        $waiting = DeathReport::factory()->for($memorial)->create();
        actingAs($user = claimant());
        sendClaim();
        $claim = DeathReport::query()->where('is_claim', true)->sole();
        actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(DeathReportQueue::class)->call('approve', $claim->id)->assertHasNoErrors();

        $memorial->refresh();
        expect($memorial->is_living)->toBeFalse()
            ->and($memorial->owner_id)->toBe($user->id)
            ->and($memorial->heirs()->count())->toBe(0)
            ->and($claim->fresh()?->memorial_id)->toBe($memorial->id)
            ->and($claim->fresh()?->status)->toBe(DeathReportStatus::Approved)
            ->and($waiting->fresh()?->status)->toBe(DeathReportStatus::Declined);
    });

    it('approves a claim on a page given by link, and refuses a wrong one', function () {
        $memorial = livingWithOwnPage('+8801722222222');
        $ordinary = Memorial::factory()->familyOnly()->create();
        actingAs(claimant());
        sendClaim('01799999999');
        $claim = DeathReport::sole();
        actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(DeathReportQueue::class)->call('approve', $claim->id)->assertHasErrors("pageFor.{$claim->id}");
        Livewire::test(DeathReportQueue::class)->set("pageFor.{$claim->id}", route('memorials.show', $ordinary))
            ->call('approve', $claim->id)->assertHasErrors("pageFor.{$claim->id}");
        expect($claim->fresh()?->status)->toBe(DeathReportStatus::Pending);

        Livewire::test(DeathReportQueue::class)->set("pageFor.{$claim->id}", route('memorials.show', $memorial).'?x=1')
            ->call('approve', $claim->id)->assertHasNoErrors();
        expect($memorial->fresh()?->is_living)->toBeFalse()
            ->and($claim->fresh()?->status)->toBe(DeathReportStatus::Approved);
    });

    it('declines a claim; the claimant is told', function () {
        actingAs($user = claimant());
        sendClaim();
        $claim = DeathReport::sole();
        actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(DeathReportQueue::class)->call('decline', $claim->id);

        actingAs($user);
        get(route('my.heir'))->assertSee(__('heirs.report.declined'))->assertSee('নিজাম উদ্দিন');
    });
});

describe('keeping files', function () {
    it('deletes files 30 days after the decision, and unfinished uploads after a day', function () {
        $decided = DeathReport::factory()->create(['is_claim' => true, 'status' => DeathReportStatus::Declined, 'decided_at' => now()]);
        $old = $decided->files()->create(['disk' => 'local', 'path' => 'claims/1/old', 'name' => 'a.pdf', 'mime' => 'application/pdf', 'uploaded_at' => now()]);
        Storage::disk('local')->put('claims/1/old', 'x');
        $waiting = DeathReport::factory()->create(['is_claim' => true]);
        $kept = $waiting->files()->create(['disk' => 'local', 'path' => 'claims/2/kept', 'name' => 'b.pdf', 'mime' => 'application/pdf', 'uploaded_at' => now()]);
        $unfinished = $waiting->files()->create(['disk' => 'local', 'path' => 'claims/2/half', 'name' => 'c.pdf', 'mime' => 'application/pdf']);

        travel(2)->days();
        artisan('otitbd:prune-claim-files')->assertSuccessful();
        expect($unfinished->fresh())->toBeNull()->and($old->fresh())->not->toBeNull();

        travel(29)->days();
        artisan('otitbd:prune-claim-files')->assertSuccessful();
        expect($old->fresh())->toBeNull()->and($kept->fresh())->not->toBeNull()
            ->and($decided->fresh())->not->toBeNull();
        Storage::disk('local')->assertMissing('claims/1/old');
    });
});

it('never puts claim files in the public media bucket', function () {
    actingAs(claimant());
    sendClaim()->instance()->startFile('a.pdf', 10, 'application/pdf');

    expect(DeathReportFile::sole()->disk)->toBe('local');
    Storage::disk('public')->assertMissing(DeathReportFile::sole()->path);
});
