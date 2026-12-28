<?php

use function Pest\Laravel\get;

it('keeps instructions inside public guides and links each guide to its own workflow', function (string $guide, string $action) {
    config()->set('features.family_tree', true);
    $url = route('guide.'.$guide);
    $step = __("guides.$guide.steps.0");

    get('/')->assertOk()->assertSee($url)->assertSeeText(__("guides.$guide.title"))->assertDontSeeText($step);
    get($url)->assertOk()->assertSeeText($step)->assertSee(route($action))
        ->assertSee('rel="canonical" href="'.$url.'"', false);
    get($url.'?lang=en')->assertOk()->assertSeeText('How to get started');
    get('/sitemap.xml')->assertOk()->assertSee($url.'?lang=en');
})->with([
    ['memorials', 'memorials.create'],
    ['tree', 'my.family'],
    ['guests', 'occasions.index'],
]);

it('hides the family guides when family tools are unavailable', function () {
    config()->set('features.family_tree', false);
    get('/')->assertDontSee(route('guide.tree'))->assertDontSee(route('guide.guests'));
    get('/sitemap.xml')->assertDontSee(route('guide.tree'))->assertDontSee(route('guide.guests'));
    get(route('guide.tree'))->assertNotFound();
    get(route('guide.guests'))->assertNotFound();
    get(route('guide.memorials'))->assertOk();
});
