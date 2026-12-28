<?php

use App\Enums\Visibility;
use App\Models\Memorial;
use App\Models\User;
use App\Support\NotableSection;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('lists only discoverable pages in the sitemap and follows privacy changes', function () {
    $public = Memorial::factory()->create();
    $living = Memorial::factory()->living(true)->create();
    $notable = Memorial::factory()->notable()->create();
    $link = Memorial::factory()->linkOnly()->create();
    $family = Memorial::factory()->familyOnly()->create();
    $hidden = Memorial::factory()->living()->create();

    $response = get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee(route('home'))->assertSee(route('districts.index'))
        ->assertSee(route('memorials.show', $public).'?lang=en')
        ->assertSee($living->slug)->assertDontSee($family->slug)->assertDontSee($link->slug)
        ->assertDontSee($hidden->slug)->assertDontSee($notable->slug)->assertDontSee('/borenno')
        ->assertDontSee('/contact')->assertDontSee('/my/')->assertDontSee('/login')->assertDontSee('/search');
    $xml = simplexml_load_string((string) $response->getContent());
    expect($xml)->toBeInstanceOf(SimpleXMLElement::class);
    get('/sitemap-2.xml')->assertNotFound();
    $public->update(['visibility' => Visibility::Family]);
    NotableSection::setEnabled(true);
    get('/sitemap.xml')->assertDontSee($public->slug)->assertSee('/borenno')->assertSee($notable->slug);
});

it('publishes canonical language variants and safe structured data', function () {
    $page = Memorial::factory()->create(['name_en' => 'A </script> & B', 'story' => 'A family story.']);
    $url = route('memorials.show', $page);
    get($url.'?utm_source=test')->assertOk()->assertSee('rel="canonical" href="'.$url.'"', false)
        ->assertSee('hreflang="en" href="'.$url.'?lang=en"', false);
    $html = get($url.'?lang=en&utm_source=test')->assertOk()->assertSee('<html lang="en">', false)
        ->assertSee('rel="canonical" href="'.$url.'?lang=en"', false)
        ->assertSee('hreflang="bn" href="'.$url.'"', false)
        ->assertSee('property="og:description" content="A family story."', false)->getContent();
    preg_match('~<script type="application/ld\+json">(.*?)</script>~s', (string) $html, $matches);
    $json = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
    expect($json['mainEntity']['name'])->toBe('A </script> & B');
    get('/?lang=en')->assertOk()->assertSee('Online memorials and family trees in Bangladesh');
});

it('leaves private links, nonconsenting profiles and utility pages out of metadata', function () {
    $link = Memorial::factory()->linkOnly()->create();
    $user = User::factory()->create();
    $living = Memorial::factory()->living()->create(['owner_id' => $user->id]);
    foreach ([route('memorials.show', [$link, 'key' => $link->link_token]), '/contact', '/login', '/contribute?m='.$link->slug] as $url) {
        get($url)->assertOk()->assertSee('content="noindex"', false)
            ->assertDontSee('rel="canonical"', false)->assertDontSee('og:title')->assertDontSee('ld+json');
    }
    actingAs($user)->get(route('memorials.show', $living))->assertOk()
        ->assertSee('content="noindex"', false)->assertDontSee('og:title');
});
