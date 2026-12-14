<?php

use App\Enums\CostCategory;
use App\Livewire\Admin\StorageCostForm;
use App\Models\Cost;
use App\Models\Media;
use App\Models\User;
use App\Support\MediaStore;
use App\Support\R2;
use App\Support\Settings;
use App\Support\StorageCost;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\travelTo;

/** Ready media in R2 of this many decimal GB. */
function storedInR2(float $gb): void
{
    Media::factory()->create(['disk' => MediaStore::R2, 'size_bytes' => (int) round($gb * StorageCost::GB)]);
}

function storageRate(int $paisa, int $free = 10): void
{
    Settings::set('storage.rate_paisa_per_gb', $paisa);
    Settings::set('storage.free_gb', $free);
}

beforeEach(function () {
    R2::fake();
    travelTo(now()->setTimezone('Asia/Dhaka')->setDate(2027, 3, 1)->setTime(2, 0)->utc());
});

it('adds last month\'s storage past the free GBs, rounded up, with a Bangla note', function () {
    storageRate(180);
    storedInR2(12.5);
    Media::factory()->create(['disk' => MediaStore::LOCAL, 'size_bytes' => 50 * StorageCost::GB]);
    Media::factory()->uploading()->create(['disk' => MediaStore::R2, 'size_bytes' => 5 * StorageCost::GB]);

    Artisan::call('otitbd:add-storage-cost');

    $cost = Cost::query()->sole();
    expect($cost->category)->toBe(CostCategory::Storage)
        ->and($cost->amount_paisa)->toBe(450)
        ->and($cost->spent_on->toDateString())->toBe('2027-02-28')
        ->and($cost->note)->toStartWith('R2 স্টোরেজ, ')
        ->and($cost->note)->toContain('২০২৭: ১২.৫ GB (১০ GB বিনা খরচে)');
});

it('counts the backups kept in R2', function () {
    storageRate(100, free: 0);
    R2::backups()?->put('database/otitbd-db-1.dump', str_repeat('x', 1000));

    expect(StorageCost::backupBytes())->toBe(1000)
        ->and(StorageCost::paisaFor(1000))->toBe(1);
});

it('adds each month once, however often it runs', function () {
    storageRate(180);
    storedInR2(20);

    Artisan::call('otitbd:add-storage-cost');
    Artisan::call('otitbd:add-storage-cost');
    travelTo(now()->addDays(20));
    Artisan::call('otitbd:add-storage-cost');

    expect(Cost::query()->count())->toBe(1);

    travelTo(now()->addMonthNoOverflow());
    Artisan::call('otitbd:add-storage-cost');

    expect(Cost::query()->count())->toBe(2);
});

it('adds nothing within the free GBs or without a rate', function () {
    storageRate(180);
    storedInR2(9.9);
    Artisan::call('otitbd:add-storage-cost');

    expect(Cost::query()->count())->toBe(0)
        ->and(Settings::get('storage.last_billed_month'))->toBe('2027-02');

    Settings::set('storage.last_billed_month', '');
    storageRate(0);
    storedInR2(100);
    Artisan::call('otitbd:add-storage-cost');

    expect(Cost::query()->count())->toBe(0);
});

it('lets an admin set the rate and see what is stored', function () {
    actingAs(User::factory()->create(['is_admin' => true]));
    storedInR2(12);

    Livewire::test(StorageCostForm::class)
        ->assertSee('১২.০ GB')
        ->set('ratePaisa', '১৮০')
        ->set('freeGb', '10')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.integrations'));

    expect(StorageCost::ratePaisa())->toBe(180)
        ->and(StorageCost::freeGb())->toBe(10);

    Livewire::test(StorageCostForm::class)->set('ratePaisa', '-1')->set('freeGb', 'x')->call('save')
        ->assertHasErrors(['ratePaisa', 'freeGb']);
});

it('lets nobody but an admin change the rate', function () {
    actingAs(User::factory()->create());

    Livewire::test(StorageCostForm::class)->assertForbidden();
});
