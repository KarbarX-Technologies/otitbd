<?php

use App\Actions\JoinTrees;
use App\Enums\RelativeRequestStatus;
use App\Jobs\DeliverRelativeRequest;
use App\Models\PersonMergeRequest;
use App\Models\RelativeRequest;
use App\Models\User;
use App\Notifications\RelativeAsks;
use App\Support\FamilyTree;
use App\Support\RelativeSearch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;
use function Pest\Laravel\travel;

const ASKERS = '+8801711111111';
const ASKEDS = '+8801722222222';

beforeEach(function () {
    config()->set('features.family_tree', true);
    Notification::fake();
});

/**
 * Two people of joined families, both with a confirmed number.
 *
 * @return array{asker: User, asked: User, one: array<string, mixed>, two: array<string, mixed>, join: PersonMergeRequest}
 */
function twoRelatives(): array
{
    [$one, $two, $join] = joinedPair();
    $one['user']->forceFill(['name' => 'করিম', 'phone' => ASKERS, 'phone_verified_at' => now()])->save();
    $two['user']->forceFill(['name' => 'হিসাবের নাম', 'phone' => ASKEDS, 'phone_verified_at' => now(), 'email' => 'asked@example.com', 'email_verified_at' => now()])->save();

    return ['asker' => $one['user'], 'asked' => $two['user'], 'one' => $one, 'two' => $two, 'join' => $join];
}

function askFor(User $asker, string $phone = ASKEDS): RelativeRequest
{
    actingAs($asker)->post(route('find.asks.store'), ['phone' => $phone])->assertRedirect(route('find.index'))->assertSessionHas('status', __('find.asked'));

    return RelativeRequest::query()->latest('id')->firstOrFail();
}

/** The asker's page; the number of a question is not the same twice. */
function askersPage(User $asker): string
{
    $html = (string) actingAs($asker)->get(route('find.index'))->assertOk()->getContent();

    return (string) preg_replace('#/asks/\d+#', '', mainOf($html));
}

/** Is there a relation for these two to see? */
function seesRelative(User $viewer, User $other): bool
{
    return (new RelativeSearch($viewer->refresh()))->rowOf($other) !== null;
}

it('shows the relation to both after a yes, and to nobody before', function () {
    ['asker' => $asker, 'asked' => $asked, 'one' => $one, 'two' => $two] = twoRelatives();
    actingAs($asker)->post(route('find.search'), ['name' => '০১৭২২-২২২২২২'])->assertOk()
        ->assertSee(__('find.ask'))->assertSee('করিম')->assertSee('০১৭১১১১১১১১')->assertDontSee('চাচা খ')->assertDontSee('হিসাবের নাম');
    expect(RelativeRequest::query()->count())->toBe(0);

    $question = askFor($asker);
    expect($question->status)->toBe(RelativeRequestStatus::Waiting)
        ->and(seesRelative($asker, $asked))->toBeFalse()->and(seesRelative($asked, $asker))->toBeFalse();
    get(route('find.index'))->assertSee('০১৭২২২২২২২২')->assertSee(__('find.waiting'))->assertDontSee('চাচা খ');

    actingAs($asked)->get(route('my.memorials'))->assertOk()->assertSee('করিম (০১৭১১১১১১১১)')->assertDontSee('চাচা ক');
    post(route('find.asks.answer', $question->id), ['answer' => 'yes'])->assertRedirect(route('find.way', $one['uncle']->slug));
    get(route('find.way', $one['uncle']->slug))->assertOk()->assertSee('চাচা ক')->assertSee('ভাই');
    get(route('my.memorials'))->assertDontSee('০১৭১১১১১১১১');

    actingAs($asker)->get(route('find.index'))->assertSee('চাচা খ')->assertSee(__('find.agreed'))->assertDontSee('০১৭২২২২২২২২');
    get(route('find.way', $two['uncle']->slug))->assertOk()->assertSee('চাচা খ');
    get(route('people.show', $two['uncle']))->assertNotFound();
    expect($question->refresh()->phone)->toBeNull()
        ->and(FamilyTree::open($one['page'], $asker)->people->has($two['uncle']->id))->toBeFalse();

    // Only between these two.
    $cousin = memberOf($one['page']);
    relativeOn($one['page'], ['name_bn' => 'আরেকজন', 'is_living' => true, 'user_id' => $cousin->id]);
    expect(seesRelative($cousin, $asked))->toBeFalse();
    actingAs($cousin)->get(route('find.way', $two['uncle']->slug))->assertNotFound();
});

it('looks the same to the asker whatever became of the question', function () {
    $pages = $reached = [];
    $cases = [
        'waiting' => fn () => null,
        'no account' => fn (User $asked) => $asked->forceFill(['phone' => '+8801733333333'])->save(),
        'not confirmed' => fn (User $asked) => $asked->forceFill(['phone_verified_at' => null])->save(),
        'no entry' => fn (User $asked, array $case) => $case['two']['uncle']->update(['user_id' => null]),
        'under 18' => fn (User $asked, array $case) => $case['two']['uncle']->update(['birth_year' => 2015]),
        'no path' => fn (User $asked, array $case) => app(JoinTrees::class)->part($case['join'], $case['two']['page']->owner),
        'turned off' => fn (User $asked) => $asked->forceFill(['phone_asks_off_at' => now()])->save(),
        'said no' => null,
        'account deleted' => null,
    ];
    foreach ($cases as $name => $change) {
        DB::beginTransaction();
        $case = twoRelatives();
        if ($change !== null) {
            $change($case['asked'], $case);
        }
        $question = askFor($case['asker']);
        if ($name === 'said no') {
            actingAs($case['asked'])->post(route('find.asks.answer', $question->id), ['answer' => 'no'])->assertRedirect(route('my.memorials'));
        }
        if ($name === 'account deleted') {
            $case['asked']->delete();
        }
        // The message is shown once, right after asking; both answers went through askFor().
        session()->forget('status');
        $pages[$name] = askersPage($case['asker']->refresh());
        $reached[$name] = $question->refresh()->status === RelativeRequestStatus::Waiting && $question->asked_id !== null;
        DB::rollBack();
    }

    expect(array_unique($pages))->toHaveCount(1)->and(reset($pages))->toContain(__('find.waiting'))
        ->and(array_keys(array_filter($reached)))->toBe(['waiting']);
    Notification::assertSentTimes(RelativeAsks::class, 3);
});

it('says nothing about a number before it is asked', function () {
    ['asker' => $asker] = twoRelatives();
    $pages = array_map(function (string $phone) use ($asker): string {
        $html = (string) actingAs($asker)->post(route('find.search'), ['name' => $phone])->assertOk()->getContent();

        return mainOf($html);
    }, [ASKEDS, '+8801799999999']);
    expect($pages[0])->toBe($pages[1]);
});

it('looks at the number only in the queue', function () {
    ['asker' => $asker] = twoRelatives();
    Queue::fake();
    expect(askFor($asker)->status)->toBe(RelativeRequestStatus::Sent);
    expect(askFor($asker, '+8801799999999')->status)->toBe(RelativeRequestStatus::Sent);
    Queue::assertPushed(DeliverRelativeRequest::class, 2);
    Queue::assertPushed(fn (DeliverRelativeRequest $job): bool => ! str_contains(serialize($job), '17222'));
});

it('sends one email, without the name or the number', function () {
    ['asker' => $asker, 'asked' => $asked] = twoRelatives();
    askFor($asker);
    askFor($asker);
    expect(RelativeRequest::query()->count())->toBe(1);
    Notification::assertSentToTimes($asked, RelativeAsks::class, 1);
    Notification::assertSentTo($asked, function (RelativeAsks $mail) use ($asked): bool {
        $text = (string) $mail->toMail($asked)->render();

        return ! str_contains($text, 'করিম') && ! str_contains($text, '1711111111') && ! str_contains($text, '১৭১১১১১১১১');
    });
});

it('ends for both when either takes it back, and does not ask again', function (string $who) {
    $case = twoRelatives();
    $question = askFor($case['asker']);
    actingAs($case['asked'])->post(route('find.asks.answer', $question->id), ['answer' => 'yes']);
    expect(seesRelative($case['asker'], $case['asked']))->toBeTrue()->and(seesRelative($case['asked'], $case['asker']))->toBeTrue();

    actingAs($case[$who])->delete(route('find.asks.stop', $question->id))->assertRedirect(route('find.index'));
    expect(seesRelative($case['asker'], $case['asked']))->toBeFalse()->and(seesRelative($case['asked'], $case['asker']))->toBeFalse();
    expect(askFor($case['asker'])->status)->toBe(RelativeRequestStatus::Sent);
    Notification::assertSentTimes(RelativeAsks::class, 1);
})->with(['asker', 'asked']);

it('ends when the trees part, and can still be stopped', function () {
    $case = twoRelatives();
    $question = askFor($case['asker']);
    actingAs($case['asked'])->post(route('find.asks.answer', $question->id), ['answer' => 'yes']);
    app(JoinTrees::class)->part($case['join'], $case['one']['page']->owner);

    expect(seesRelative($case['asker'], $case['asked']))->toBeFalse();
    actingAs($case['asker'])->get(route('find.index'))->assertOk()->assertSee(__('find.no_way_now'))->assertSee(route('find.asks.stop', $question->id))->assertDontSee('চাচা খ');
});

it('ends when they give up their entry', function () {
    $case = twoRelatives();
    $question = askFor($case['asker']);
    actingAs($case['asked'])->post(route('find.asks.answer', $question->id), ['answer' => 'yes']);
    $case['two']['uncle']->update(['user_id' => null]);
    expect(seesRelative($case['asker'], $case['asked']))->toBeFalse();
    actingAs($case['asker'])->get(route('find.way', $case['two']['uncle']->slug))->assertNotFound();
});

it('respects a no for six months', function () {
    ['asker' => $asker, 'asked' => $asked] = twoRelatives();
    $question = askFor($asker);
    actingAs($asked)->post(route('find.asks.answer', $question->id), ['answer' => 'no'])->assertRedirect();
    foreach ([[40, RelativeRequestStatus::Sent], [120, RelativeRequestStatus::Sent], [40, RelativeRequestStatus::Waiting]] as [$days, $status]) {
        travel($days)->days();
        artisan('otitbd:forget-relative-requests')->assertSuccessful();
        expect(askFor($asker)->status)->toBe($status);
    }
});

it('stops all questions when asked to, and starts them again from the account', function () {
    ['asker' => $asker, 'asked' => $asked, 'one' => $one] = twoRelatives();
    $question = askFor($asker);
    // Another question whose person has deleted their account must not turn up here.
    $lost = RelativeRequest::factory()->create(['status' => RelativeRequestStatus::Waiting, 'asked_id' => null]);
    actingAs($asked)->post(route('find.asks.answer', $question->id), ['answer' => 'never']);
    expect($asked->refresh()->phone_asks_off_at)->not->toBeNull()
        ->and(RelativeRequest::query()->waitingFor($asked)->count())->toBe(0);
    post(route('find.asks.answer', $lost->id), ['answer' => 'yes'])->assertNotFound();
    get(route('account.edit'))->assertSee(__('find.asks_switch'))->assertSee(__('find.is_off'));

    put(route('find.asks.allow'), ['allow' => '1'])->assertRedirect(route('account.edit').'#findable');
    expect($asked->refresh()->phone_asks_off_at)->toBeNull();
});

it('refuses who may not ask, and tells them why', function (Closure $change, string $why) {
    $case = twoRelatives();
    $change($case['asker'], $case['one']['uncle']);
    actingAs($case['asker'])->post(route('find.asks.store'), ['phone' => ASKEDS])->assertSessionHasErrors(['phone' => __('find.'.$why)]);
    expect(RelativeRequest::query()->count())->toBe(0);
})->with([
    'no confirmed number' => [fn (User $user) => $user->forceFill(['phone_verified_at' => null])->save(), 'cannot_ask_phone'],
    'no entry' => [fn (User $user, $entry) => $entry->update(['user_id' => null]), 'cannot_ask_unclaimed'],
    'no birth year' => [fn (User $user, $entry) => $entry->update(['birth_year' => null]), 'cannot_ask_age'],
    'own number' => [fn (User $user) => User::query()->where('phone', ASKEDS)->delete() && $user->forceFill(['phone' => ASKEDS])->save(), 'cannot_ask_self'],
]);

it('allows five numbers a day and twenty a month, counting those taken back', function () {
    ['asker' => $asker] = twoRelatives();
    foreach (range(1, 5) as $i) {
        delete(route('find.asks.stop', askFor($asker, '+880175000000'.$i)->id));
    }
    post(route('find.asks.store'), ['phone' => ASKEDS])->assertSessionHasErrors(['phone' => __('find.cannot_ask_limit')]);

    RelativeRequest::factory()->count(15)->create(['asker_id' => $asker->id, 'created_at' => now()->subDays(3)]);
    travel(2)->days();
    post(route('find.asks.store'), ['phone' => ASKEDS])->assertSessionHasErrors(['phone' => __('find.cannot_ask_limit')]);
    travel(29)->days();
    askFor($asker);
});

it('lets nobody else answer or stop a question', function () {
    ['asker' => $asker, 'asked' => $asked, 'one' => $one] = twoRelatives();
    $question = askFor($asker);
    foreach ([$asker, $one['page']->owner, User::factory()->create(['is_admin' => true])] as $other) {
        actingAs($other)->post(route('find.asks.answer', $question->id), ['answer' => 'yes'])->assertNotFound();
    }
    actingAs($one['page']->owner)->delete(route('find.asks.stop', $question->id))->assertNotFound();
    // Before a yes, the one asked answers; there is nothing of theirs to stop.
    actingAs($asked)->delete(route('find.asks.stop', $question->id))->assertNotFound();
    post(route('find.asks.answer', $question->id), ['answer' => 'maybe'])->assertStatus(422);

    delete(route('find.asks.stop', $question->id))->assertNotFound();
    actingAs($asker)->delete(route('find.asks.stop', $question->id))->assertRedirect();
    actingAs($asked)->get(route('my.memorials'))->assertDontSee('করিম (');
    post(route('find.asks.answer', $question->id), ['answer' => 'yes'])->assertNotFound();
});

it('answers at once from a tree that already shows the number, and only there', function () {
    ['asker' => $asker, 'one' => $one, 'two' => $two] = twoRelatives();
    relativeOn($one['page'], ['name_bn' => 'ঘরের মানুষ', 'is_living' => true, 'birth_year' => 1970, 'phone' => '+8801744444444']);
    relativeOn($two['page'], ['name_bn' => 'পরের মানুষ', 'is_living' => true, 'birth_year' => 1970, 'phone' => '+8801755555555']);

    actingAs($asker)->post(route('find.search'), ['name' => '01744444444'])->assertSee('ঘরের মানুষ')->assertDontSee(__('find.ask_text'));
    post(route('find.search'), ['name' => '01755555555'])->assertDontSee('পরের মানুষ')->assertSee(__('find.ask_text'));
    // A number in a tree is never used to ask anyone.
    expect(askFor($asker, '+8801755555555')->status)->toBe(RelativeRequestStatus::Sent);
    post(route('find.search'), ['name' => '01744'])->assertSee(__('find.bad_number'));
});

it('keeps the number encrypted and forgets it after 30 days', function () {
    ['asker' => $asker] = twoRelatives();
    $question = askFor($asker);
    $raw = (string) DB::table('relative_requests')->where('id', $question->id)->value('phone');
    expect($raw)->not->toContain('1722222222')->and($question->phone)->toBe(ASKEDS);

    travel(31)->days();
    get(route('find.index'))->assertDontSee('০১৭২২২২২২২২');
    artisan('otitbd:forget-relative-requests')->assertSuccessful();
    expect(RelativeRequest::query()->count())->toBe(0);
});

it('is closed to visitors, and while the family tree is off', function () {
    post(route('find.asks.store'), ['phone' => ASKEDS])->assertRedirect(route('login'));
    config()->set('features.family_tree', false);
    actingAs(User::factory()->create())->post(route('find.asks.store'), ['phone' => ASKEDS])->assertNotFound();
});
