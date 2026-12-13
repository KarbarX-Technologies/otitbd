<?php

use App\Enums\DatePrecision;
use App\Models\Memorial;
use App\Models\Union;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withSession;

describe('who may open a page', function () {
    it('shows a public page to anyone, and lets search engines list it', function () {
        $memorial = Memorial::factory()->create();

        get(route('memorials.show', $memorial))
            ->assertOk()
            ->assertSee('রহিমা খাতুন')
            ->assertDontSee('<meta name="robots" content="noindex">', false);
    });

    it('hides a family-only page', function () {
        $memorial = Memorial::factory()->familyOnly()->create();

        get(route('memorials.show', $memorial))->assertNotFound();
        get(route('memorials.show', [$memorial, 'key' => $memorial->link_token]))->assertNotFound();
    });

    it('opens a link-only page only with its secret key, and keeps it out of search engines', function () {
        $memorial = Memorial::factory()->linkOnly()->create();

        get(route('memorials.show', $memorial))->assertNotFound();
        get(route('memorials.show', [$memorial, 'key' => 'wrong']))->assertNotFound();
        get(route('memorials.show', [$memorial, 'key' => $memorial->link_token]))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex">', false);
    });

    it('never shows a living person without consent, even on a public page', function () {
        $memorial = Memorial::factory()->living()->create();

        get(route('memorials.show', $memorial))->assertNotFound();
    });

    it('shows a living person who consented', function () {
        get(route('memorials.show', Memorial::factory()->living(consented: true)->create()))->assertOk();
    });

    it('shows a family-only or link-only page to its owner, and to no other signed-in person', function () {
        $owner = User::factory()->create();
        $family = Memorial::factory()->familyOnly()->create(['owner_id' => $owner->id]);
        $link = Memorial::factory()->linkOnly()->create(['owner_id' => $owner->id]);

        actingAs(User::factory()->create());
        get(route('memorials.show', $family))->assertNotFound();
        get(route('memorials.show', $link))->assertNotFound();

        actingAs($owner);
        get(route('memorials.show', $family))->assertOk()->assertSee(route('memorials.edit', $family));
        get(route('memorials.show', $link))->assertOk();
    });

    it('shows the edit link to the owner only', function () {
        $memorial = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);

        get(route('memorials.show', $memorial))->assertOk()->assertDontSee(route('memorials.edit', $memorial));
    });

    it('does not put the secret key on a public page', function () {
        $memorial = Memorial::factory()->create();

        get(route('memorials.show', $memorial))->assertDontSee($memorial->link_token);
    });
});

it('shows dates, place and years with Bengali numerals', function () {
    $union = Union::factory()->create();
    $union->upazila->update(['name_bn' => 'বাকেরগঞ্জ']);
    $union->upazila->district->update(['name_bn' => 'বরিশাল']);
    $memorial = Memorial::factory()->create([
        'birth_date' => '1948-07-03', 'birth_precision' => DatePrecision::Day,
        'village' => 'শিমুলতলী', 'district_id' => $union->upazila->district_id, 'upazila_id' => $union->upazila_id, 'union_id' => $union->id,
    ]);

    get(route('memorials.show', $memorial))
        ->assertSee('১৯৪৮ – ২০১৯')
        ->assertSee('গ্রাম শিমুলতলী, বাকেরগঞ্জ, বরিশাল')
        ->assertSee('জন্ম ৩ জুলাই ১৯৪৮')
        ->assertSee('মৃত্যু ১৪ মার্চ ২০১৯');
});

it('marks a rough date', function () {
    $memorial = Memorial::factory()->diedAbout(1971)->create();

    get(route('memorials.show', $memorial))->assertSee('১৯৪৮ – আনু. ১৯৭১')->assertDontSee('মৃত্যু ১ জানুয়ারি');
});

it('shows the life story as plain text, one paragraph per block', function () {
    $memorial = Memorial::factory()->create(['story' => "প্রথম কথা।\n\nদ্বিতীয় <script>alert(1)</script> কথা।"]);

    get(route('memorials.show', $memorial))
        ->assertSee('জীবনের গল্প')
        ->assertSee('<p class="leading-[1.85]">প্রথম কথা।</p>', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;', false);
});

it('hides the story section when there is no story', function () {
    get(route('memorials.show', Memorial::factory()->create()))->assertDontSee('জীবনের গল্প');
});

it('says how long the page is funded, and always offers to contribute', function () {
    get(route('memorials.show', Memorial::factory()->create(['funded_until' => 2036])))
        ->assertSee('এই পাতার খরচ ২০৩৬ সাল পর্যন্ত মেটানো আছে।')
        ->assertSee(route('contribute'));

    get(route('memorials.show', Memorial::factory()->create()))
        ->assertDontSee('সাল পর্যন্ত মেটানো')
        ->assertSee(route('contribute'));
});

it('offers sharing on WhatsApp and Facebook with the page link', function () {
    $memorial = Memorial::factory()->create();
    $url = urlencode(route('memorials.show', $memorial));

    get(route('memorials.show', $memorial))
        ->assertSee('https://www.facebook.com/sharer/sharer.php?u='.$url, false)
        ->assertSee('https://wa.me/?text=', false);
});

it('speaks English when asked', function () {
    $memorial = Memorial::factory()->create(['birth_date' => '1948-07-03', 'birth_precision' => DatePrecision::Day]);

    withSession(['locale' => 'en'])->get(route('memorials.show', $memorial))
        ->assertSee('Rahima Khatun')
        ->assertSee('Born 3 July 1948');
});
