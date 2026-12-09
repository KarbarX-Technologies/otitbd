<?php

use App\Livewire\SearchForm;
use App\Models\District;
use App\Models\Union;
use App\Models\Upazila;
use Database\Seeders\AreaSeeder;
use Livewire\Livewire;

use function Pest\Laravel\seed;

/**
 * Two districts, one upazila in each, one union in Bakerganj.
 *
 * @return array{barishal: District, cumilla: District, bakerganj: Upazila, debidwar: Upazila, union: Union}
 */
function areas(): array
{
    $barishal = District::factory()->create(['name_en' => 'Barishal', 'name_bn' => 'বরিশাল']);
    $cumilla = District::factory()->create(['name_en' => 'Cumilla', 'name_bn' => 'কুমিল্লা']);
    $bakerganj = Upazila::factory()->for($barishal)->create(['name_en' => 'Bakerganj', 'name_bn' => 'বাকেরগঞ্জ']);
    $debidwar = Upazila::factory()->for($cumilla)->create(['name_en' => 'Debidwar', 'name_bn' => 'দেবিদ্বার']);
    $union = Union::factory()->for($bakerganj)->create(['name_en' => 'Chandradighi', 'name_bn' => 'চন্দ্রদিঘি']);

    return compact('barishal', 'cumilla', 'bakerganj', 'debidwar', 'union');
}

it('lists only the upazilas of the chosen district', function () {
    $a = areas();

    Livewire::test(SearchForm::class)
        ->assertDontSee('বাকেরগঞ্জ')
        ->set('district', $a['barishal']->id)
        ->assertSee('বাকেরগঞ্জ')
        ->assertDontSee('দেবিদ্বার');
});

it('lists the unions of the chosen upazila', function () {
    $a = areas();

    Livewire::test(SearchForm::class)
        ->set('district', $a['barishal']->id)
        ->set('upazila', $a['bakerganj']->id)
        ->assertSee('চন্দ্রদিঘি');
});

it('clears the lower levels when a higher one changes', function () {
    $a = areas();

    Livewire::test(SearchForm::class)
        ->set('district', $a['barishal']->id)
        ->set('upazila', $a['bakerganj']->id)
        ->set('union', $a['union']->id)
        ->set('district', $a['cumilla']->id)
        ->assertSet('upazila', null)
        ->assertSet('union', null);
});

it('ignores an upazila that is not in the chosen district', function () {
    $a = areas();

    Livewire::test(SearchForm::class, ['district' => $a['barishal']->id, 'upazila' => $a['debidwar']->id])
        ->assertSet('upazila', null);
});

it('keeps the typed name and village', function () {
    $a = areas();

    Livewire::test(SearchForm::class, ['query' => 'রহিমা', 'village' => 'শিমুলতলী'])
        ->set('district', $a['barishal']->id)
        ->assertSet('query', 'রহিমা')
        ->assertSet('village', 'শিমুলতলী')
        ->assertSee('শিমুলতলী');
});

it('shows area names in English when English is chosen', function () {
    $a = areas();
    app()->setLocale('en');

    Livewire::test(SearchForm::class)
        ->set('district', $a['barishal']->id)
        ->assertSee('Barishal')
        ->assertSee('Bakerganj');
});

it('lets the pickers match old spellings and the other language', function () {
    District::factory()->create(['name_en' => 'Cumilla', 'name_bn' => 'কুমিল্লা', 'aliases' => ['Comilla']]);

    Livewire::test(SearchForm::class)
        ->assertSeeHtml('Comilla')
        ->assertSeeHtml('Cumilla');
});

it('renders the chosen area without JavaScript', function () {
    $a = areas();

    Livewire::test(SearchForm::class, ['district' => $a['barishal']->id])
        ->assertSeeHtml('name="district" value="'.$a['barishal']->id.'"')
        ->assertSeeHtml('value="বরিশাল"');
});

it('fills district, upazila and union from the phone position', function () {
    seed(AreaSeeder::class);
    $charadi = Union::where('name_bn', 'চরাদি')->sole();

    Livewire::test(SearchForm::class)
        ->call('useLocation', 22.6093, 90.4117)
        ->assertReturned(true)
        ->assertSet('district', $charadi->upazila->district_id)
        ->assertSet('upazila', $charadi->upazila_id)
        ->assertSet('union', $charadi->id)
        ->assertDispatched('area-located', district: $charadi->upazila->district_id);
});

it('leaves the filters alone for a position abroad or a bad one', function () {
    seed(AreaSeeder::class);

    Livewire::test(SearchForm::class)
        ->call('useLocation', 28.6, 77.2)
        ->assertReturned(false)
        ->call('useLocation', 'x', 999)
        ->assertReturned(false)
        ->assertSet('district', null)
        ->assertNotDispatched('area-located');
});
