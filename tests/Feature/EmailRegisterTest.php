<?php

use App\Models\User;
use App\Notifications\AlreadyRegistered;
use App\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

beforeEach(fn () => Notification::fake());

/**
 * @param  array<string, string>  $extra
 * @return TestResponse<Response>
 */
function registerByEmail(string $email = 'Rahim@Example.com ', array $extra = []): TestResponse
{
    return post(route('register.store'), [
        'login' => $email,
        'password' => 'a-long-secret',
        'password_confirmation' => 'a-long-secret',
        ...$extra,
    ]);
}

/** The link in the last confirmation email sent to this user. */
function confirmLink(User $user): string
{
    $url = null;
    Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$url): bool {
        $url = $notification->toMail($user)->actionUrl;

        return true;
    });

    return (string) $url;
}

describe('registering', function () {
    it('shows the form, linked from the login page', function () {
        get(route('login'))->assertSee(route('register'));
        get(route('register'))->assertOk()->assertSee('name="login"', false)->assertSee('name="name"', false);
    });

    it('creates an unconfirmed account, sends the link and signs nobody in', function () {
        registerByEmail()->assertRedirect(route('register.check'));

        $user = User::sole();
        expect($user->email)->toBe('rahim@example.com')
            ->and($user->email_verified_at)->toBeNull()
            ->and($user->phone)->toBeNull()
            ->and(Hash::check('a-long-secret', $user->password))->toBeTrue();
        Notification::assertSentTo($user, VerifyEmail::class);
        assertGuest();
        get(route('register.check'))->assertOk()->assertSee('rahim@example.com');
    });

    it('keeps a name only when one is given', function () {
        registerByEmail(extra: ['name' => 'রহিম উদ্দিন']);
        expect(User::sole()->name)->toBe('রহিম উদ্দিন');
    });

    it('refuses a bad email, a short password or two different passwords', function () {
        registerByEmail('not-an@email@')->assertSessionHasErrors('login');
        registerByEmail(extra: ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        registerByEmail(extra: ['password_confirmation' => 'something-else'])->assertSessionHasErrors('password');

        expect(User::count())->toBe(0);
    });

    it('leaves a confirmed account alone and tells its owner, showing the stranger the same page', function () {
        $owner = User::factory()->create(['phone' => null, 'email' => 'rahim@example.com', 'email_verified_at' => now(), 'password' => 'owners-secret']);

        registerByEmail()->assertRedirect(route('register.check'));

        expect(User::count())->toBe(1)
            ->and(Hash::check('owners-secret', $owner->fresh()->password))->toBeTrue();
        Notification::assertSentTo($owner, AlreadyRegistered::class);
        Notification::assertNotSentTo($owner, VerifyEmail::class);
    });

    it('gives an unconfirmed account the newest password, so nobody can hold an email they do not own', function () {
        $squatter = User::factory()->create(['phone' => null, 'email' => 'rahim@example.com', 'password' => 'squatters-secret']);

        registerByEmail();

        expect(User::count())->toBe(1)
            ->and(Hash::check('a-long-secret', $squatter->fresh()->password))->toBeTrue();
    });
});

describe('the confirmation link', function () {
    it('confirms the email and signs in', function () {
        registerByEmail();
        $user = User::sole();

        get(confirmLink($user))->assertRedirect(route('my.memorials'));

        expect($user->fresh()->email_verified_at)->not->toBeNull();
        assertAuthenticatedAs($user);
    });

    it('signs in once only', function () {
        registerByEmail();
        $user = User::sole();
        $link = confirmLink($user);
        get($link);
        auth()->logout();

        get($link)->assertRedirect(route('login'));

        assertGuest();
    });

    it('fails when changed, expired, or made for an earlier email', function () {
        registerByEmail();
        $user = User::sole();
        $link = confirmLink($user);

        get($link.'x')->assertRedirect(route('register'));
        get(str_replace('/'.$user->id.'/', '/'.($user->id + 1).'/', $link))->assertRedirect(route('register'));

        $user->forceFill(['email' => 'other@example.com'])->save();
        get($link)->assertRedirect(route('register'));
        $user->forceFill(['email' => 'rahim@example.com'])->save();

        travel(61)->minutes();
        get($link)->assertRedirect(route('register'));

        expect($user->fresh()->email_verified_at)->toBeNull();
        assertGuest();
    });
});

describe('sending the link again', function () {
    it('sends a new link for an unconfirmed email', function () {
        registerByEmail();
        travel(61)->seconds();

        post(route('register.resend'), ['email' => 'rahim@example.com'])->assertRedirect(route('register.check'));

        Notification::assertSentToTimes(User::sole(), VerifyEmail::class, 2);
    });

    it('says the same and sends nothing for an email nobody registered', function () {
        post(route('register.resend'), ['email' => 'nobody@example.com'])->assertRedirect(route('register.check'))->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    });

    it('sends one email a minute and five an hour per address', function () {
        registerByEmail();
        post(route('register.resend'), ['email' => 'rahim@example.com'])->assertSessionHasErrors('email');

        foreach (range(1, 4) as $minute) {
            travel(61)->seconds();
            post(route('register.resend'), ['email' => 'rahim@example.com'])->assertSessionHasNoErrors();
        }
        travel(61)->seconds();
        post(route('register.resend'), ['email' => 'rahim@example.com'])->assertSessionHasErrors('email');

        Notification::assertSentToTimes(User::sole(), VerifyEmail::class, 5);
    });
});

describe('logging in by email', function () {
    it('works once confirmed, whatever the letter case', function () {
        $user = User::factory()->create(['phone' => null, 'email' => 'rahim@example.com', 'email_verified_at' => now(), 'password' => 'a-long-secret']);

        post(route('login.password.attempt'), ['login' => ' RAHIM@example.com', 'password' => 'a-long-secret'])->assertRedirect(route('my.memorials'));

        assertAuthenticatedAs($user);
    });

    it('asks to confirm the email first, offering a new link', function () {
        registerByEmail();

        post(route('login.password.attempt'), ['login' => 'rahim@example.com', 'password' => 'a-long-secret'])
            ->assertSessionHasErrors(['login' => __('auth.email_unconfirmed')]);

        assertGuest();
        get(route('register.check'))->assertOk()->assertSee('rahim@example.com');
    });

    it('gives a wrong password on an unconfirmed email the usual answer', function () {
        registerByEmail();

        post(route('login.password.attempt'), ['login' => 'rahim@example.com', 'password' => 'not-it'])
            ->assertSessionHasErrors(['login' => __('auth.password_wrong')]);
    });

    it('does not show the register form to someone signed in', function () {
        actingAs(User::factory()->create())->get(route('register'))->assertRedirect();
    });
});

it('forgets unconfirmed email accounts after a day, but no other account', function () {
    $unconfirmed = User::factory()->create(['phone' => null, 'email' => 'a@example.com']);
    $confirmed = User::factory()->create(['phone' => null, 'email' => 'b@example.com', 'email_verified_at' => now()]);
    $phone = User::factory()->create();
    travel(25)->hours();
    $fresh = User::factory()->create(['phone' => null, 'email' => 'c@example.com']);

    artisan('model:prune', ['--model' => [User::class]]);

    expect(User::pluck('id')->sort()->values()->all())->toBe(collect([$confirmed->id, $phone->id, $fresh->id])->sort()->values()->all())
        ->and($unconfirmed->id)->not->toBeIn(User::pluck('id')->all());
});
