<?php

use App\Actions\IssueOtp;
use App\Actions\VerifyOtp;
use App\Models\OtpCode;
use App\Models\SmsMessage;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\assertAuthenticated;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;
use function Pest\Laravel\withSession;

const PHONE = '+8801712345678';

/** Ask for a code for PHONE and return the code the SMS carried. */
function sentCode(string $phone = PHONE): string
{
    $code = null;
    Log::shouldReceive('info')->once()->withArgs(function (string $message) use (&$code): bool {
        preg_match('/OtitBD code: (\d{6})/', $message, $match);
        $code = $match[1] ?? null;

        return true;
    });

    app(IssueOtp::class)->handle($phone, '127.0.0.1');

    return (string) $code;
}

describe('the code', function () {
    it('is six digits, stored only as a hash, and the SMS is recorded', function () {
        $code = sentCode();

        $otp = OtpCode::sole();
        expect($code)->toMatch('/^\d{6}$/')
            ->and($otp->code_hash)->not->toContain($code)
            ->and(password_verify($code, $otp->code_hash))->toBeTrue();
        expect(SmsMessage::sole()->only(['phone', 'event', 'cost_paisa']))->toBe(['phone' => PHONE, 'event' => 'otp', 'cost_paisa' => 0]);
    });

    it('works once only', function () {
        $code = sentCode();

        expect(app(VerifyOtp::class)->handle(PHONE, $code))->toBeTrue()
            ->and(app(VerifyOtp::class)->handle(PHONE, $code))->toBeFalse();
    });

    it('expires after five minutes', function () {
        $code = sentCode();
        travel(5)->minutes();
        travel(1)->seconds();

        expect(app(VerifyOtp::class)->handle(PHONE, $code))->toBeFalse();
    });

    it('dies after five wrong tries, even if the sixth is right', function () {
        $code = sentCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        foreach (range(1, 5) as $try) {
            expect(app(VerifyOtp::class)->handle(PHONE, $wrong))->toBeFalse();
        }
        expect(app(VerifyOtp::class)->handle(PHONE, $code))->toBeFalse();
    });

    it('is replaced by a newer code', function () {
        $first = sentCode();
        travel(61)->seconds();
        $second = sentCode();

        expect($first === $second || ! app(VerifyOtp::class)->handle(PHONE, $first))->toBeTrue()
            ->and(app(VerifyOtp::class)->handle(PHONE, $second))->toBeTrue();
    });

    it('belongs to its own phone only', function () {
        $code = sentCode();

        expect(app(VerifyOtp::class)->handle('+8801812345678', $code))->toBeFalse();
    });
});

describe('SMS limits', function () {
    it('allows one code a minute per phone', function () {
        sentCode();

        expect(fn () => app(IssueOtp::class)->handle(PHONE, '127.0.0.1'))->toThrow(ValidationException::class);
        expect(app(IssueOtp::class)->waitSeconds(PHONE, '127.0.0.1'))->toBeGreaterThan(0)->toBeLessThanOrEqual(60);
    });

    it('allows five codes an hour per phone', function () {
        foreach (range(1, 5) as $i) {
            sentCode();
            travel(61)->seconds();
        }

        expect(fn () => app(IssueOtp::class)->handle(PHONE, '127.0.0.1'))->toThrow(ValidationException::class);
    });

    it('allows twenty codes an hour from one connection', function () {
        Log::shouldReceive('info')->times(20);
        foreach (range(10, 29) as $i) {
            app(IssueOtp::class)->handle('+88017123456'.$i, '10.0.0.1');
        }

        expect(fn () => app(IssueOtp::class)->handle('+8801912345678', '10.0.0.1'))->toThrow(ValidationException::class);
    });

    it('sends nothing on the live site while SMS only goes to the log', function () {
        app()['env'] = 'production';

        // The live site checks the form token (tests skip that check), so send one.
        withSession(['_token' => 'token'])
            ->post(route('login.send'), ['_token' => 'token', 'phone' => '01712345678'])
            ->assertSessionHasErrors('phone');
        expect(OtpCode::count())->toBe(0)->and(SmsMessage::count())->toBe(0);
    });
});

describe('signing in', function () {
    it('shows the phone step', function () {
        get(route('login'))->assertOk()->assertSee('মোবাইল নম্বর')->assertSee('noindex', false);
    });

    it('sends a code and asks for it', function () {
        Log::shouldReceive('info')->once();

        post(route('login.send'), ['phone' => '০১৭১২-৩৪৫৬৭৮'])->assertRedirect(route('login.code'));
        get(route('login.code'))->assertOk()->assertSee('০১৭১২৩৪৫৬৭৮');
        expect(OtpCode::sole()->phone)->toBe(PHONE);
    });

    it('refuses a number that is not a Bangladesh mobile', function () {
        post(route('login.send'), ['phone' => '12345'])->assertSessionHasErrors('phone');
        expect(OtpCode::count())->toBe(0);
    });

    it('sends the code step back to the phone step when no code was asked for', function () {
        get(route('login.code'))->assertRedirect(route('login'));
        post(route('login.verify'), ['code' => '123456'])->assertRedirect(route('login'));
    });

    it('opens a new account for a number never seen before', function () {
        $code = sentCode();

        withSession(['otp_login.phone' => PHONE])
            ->post(route('login.verify'), ['code' => $code])
            ->assertRedirect(route('my.memorials'));

        $user = User::sole();
        expect($user->phone)->toBe(PHONE)->and($user->phone_verified_at)->not->toBeNull();
        assertAuthenticatedAs($user);
    });

    it('signs in the existing account for a known number', function () {
        $user = User::factory()->create(['phone' => PHONE]);
        $code = sentCode();

        withSession(['otp_login.phone' => PHONE])->post(route('login.verify'), ['code' => $code]);

        assertAuthenticatedAs($user);
        expect(User::count())->toBe(1);
    });

    it('accepts the code typed in Bengali digits', function () {
        $code = sentCode();
        $bengali = strtr($code, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);

        withSession(['otp_login.phone' => PHONE])->post(route('login.verify'), ['code' => $bengali]);

        assertAuthenticated();
    });

    it('refuses a wrong code', function () {
        $code = sentCode();

        withSession(['otp_login.phone' => PHONE])
            ->post(route('login.verify'), ['code' => $code === '000000' ? '111111' : '000000'])
            ->assertSessionHasErrors('code');

        assertGuest();
        expect(User::count())->toBe(0);
    });

    it('returns to the page the visitor came for', function () {
        $code = sentCode();

        withSession(['otp_login.phone' => PHONE, 'url.intended' => route('memorials.create')])
            ->post(route('login.verify'), ['code' => $code])
            ->assertRedirect(route('memorials.create'));
    });

    it('signs out', function () {
        actingAs(User::factory()->create());

        get(route('my.memorials'))->assertSee('লগ আউট');
        post(route('logout'))->assertRedirect(route('home'));
        assertGuest();
    });

    it('does not show the login page to someone signed in', function () {
        actingAs(User::factory()->create());

        get(route('login'))->assertRedirect(route('my.memorials'));
    });
});

it('forgets codes after a day', function () {
    sentCode();
    travel(25)->hours();

    artisan('model:prune', ['--model' => [OtpCode::class]]);

    expect(OtpCode::count())->toBe(0);
});
