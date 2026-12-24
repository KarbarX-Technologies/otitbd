<?php

use App\Models\OtpCode;
use App\Models\SmsMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

/**
 * Send the register form with a phone number and return the code the SMS carried.
 *
 * @param  array<string, string>  $extra
 */
function registerByPhone(array $extra = []): string
{
    $code = null;
    Log::shouldReceive('info')->once()->withArgs(function (string $message) use (&$code): bool {
        preg_match('/OtitBD code: (\d{6})/', $message, $match);
        $code = $match[1] ?? null;

        return true;
    });

    post(route('register.store'), [
        'login' => '০১৭১২-৩৪৫৬৭৮',
        'password' => 'a-long-secret',
        'password_confirmation' => 'a-long-secret',
        ...$extra,
    ])->assertSessionHasNoErrors()->assertRedirect(route('login.code'));

    return (string) $code;
}

/** @return TestResponse<Response> */
function enterCode(string $code): TestResponse
{
    return post(route('login.verify'), ['code' => $code]);
}

function wrongCode(string $code): string
{
    return $code === '111111' ? '222222' : '111111';
}

it('opens the account with its password once the code is right, for one SMS', function () {
    $code = registerByPhone(['name' => 'রহিম উদ্দিন']);

    expect(User::count())->toBe(0);
    assertGuest();
    get(route('login.code'))->assertOk()->assertSee('০১৭১২৩৪৫৬৭৮');

    enterCode($code)->assertRedirect(route('my.memorials'));

    $user = User::sole();
    expect($user->phone)->toBe('+8801712345678')
        ->and($user->phone_verified_at)->not->toBeNull()
        ->and($user->name)->toBe('রহিম উদ্দিন')
        ->and(Hash::check('a-long-secret', (string) $user->password))->toBeTrue()
        ->and(SmsMessage::count())->toBe(1);
    assertAuthenticatedAs($user);

    post(route('logout'));
    post(route('login.password.attempt'), ['login' => '01712345678', 'password' => 'a-long-secret'])->assertRedirect(route('my.memorials'));
    assertAuthenticatedAs($user);
    expect(SmsMessage::count())->toBe(1);
});

it('never keeps the typed password readable while waiting for the code', function () {
    registerByPhone();

    expect(serialize(session()->all()))->not->toContain('a-long-secret');
});

it('changes nothing on an existing account until the code is right', function () {
    $user = User::factory()->create(['phone' => '+8801712345678', 'password' => 'old-secret-1', 'name' => 'করিম']);
    DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    $code = registerByPhone(['name' => 'অন্য নাম']);
    enterCode(wrongCode($code))->assertSessionHasErrors('code');
    assertGuest();
    expect(Hash::check('old-secret-1', (string) $user->fresh()?->password))->toBeTrue();

    enterCode($code);
    assertAuthenticatedAs($user);
    expect(User::count())->toBe(1)
        ->and(Hash::check('a-long-secret', (string) $user->fresh()?->password))->toBeTrue()
        ->and($user->fresh()?->name)->toBe('করিম')
        ->and(DB::table('sessions')->where('id', 'other-device')->exists())->toBeFalse();
});

it('drops a half-finished registration when "forgot password" is used instead', function () {
    $user = User::factory()->create(['phone' => '+8801712345678', 'password' => 'old-secret-1']);
    registerByPhone();
    travel(61)->seconds();

    $code = null;
    Log::shouldReceive('info')->once()->withArgs(function (string $message) use (&$code): bool {
        preg_match('/OtitBD code: (\d{6})/', $message, $match);
        $code = $match[1] ?? null;

        return true;
    });
    post(route('password.email'), ['login' => '01712345678']);
    enterCode((string) $code)->assertRedirect(route('account.edit').'#password');

    expect(Hash::check('old-secret-1', (string) $user->fresh()?->password))->toBeTrue();
});

it('refuses a bad number or a short password without sending an SMS', function () {
    $form = ['login' => '01712345678', 'password' => 'a-long-secret', 'password_confirmation' => 'a-long-secret'];

    post(route('register.store'), [...$form, 'login' => '12345'])->assertSessionHasErrors('login');
    post(route('register.store'), [...$form, 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
    post(route('register.store'), [...$form, 'password_confirmation' => 'different-one'])->assertSessionHasErrors('password');

    expect(OtpCode::count())->toBe(0)->and(SmsMessage::count())->toBe(0);
});

it('brings an invited person back to their invitation', function () {
    $code = registerByPhone();
    session()->put('url.intended', url('/join/some-token'));

    enterCode($code)->assertRedirect(url('/join/some-token'));
});

it('suggests a password only to someone who has none', function () {
    actingAs(User::factory()->create(['password' => null]))->get(route('my.memorials'))
        ->assertOk()->assertSee(__('account.password_nudge'))->assertSee(route('account.edit').'#password');
    actingAs(User::factory()->create(['password' => 'a-long-secret']))->get(route('my.memorials'))
        ->assertOk()->assertDontSee(__('account.password_nudge'));
});
