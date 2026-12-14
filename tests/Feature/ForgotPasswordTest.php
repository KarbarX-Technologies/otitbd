<?php

use App\Http\Controllers\AccountController;
use App\Models\User;
use App\Notifications\ResetPasswordLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;
use function Pest\Laravel\travel;

beforeEach(fn () => Notification::fake());

/** The token in the reset email sent to this person. */
function resetToken(User $user): string
{
    $token = null;
    Notification::assertSentTo($user, ResetPasswordLink::class, function (ResetPasswordLink $notification) use (&$token): bool {
        $token = $notification->token;

        return true;
    });

    return (string) $token;
}

/**
 * @return array<string, string>
 */
function newPassword(User $user, string $token, string $password = 'brand-new-secret'): array
{
    return ['token' => $token, 'email' => (string) $user->email, 'password' => $password, 'password_confirmation' => $password];
}

/** Ask for a code on the forgot-password page and return the code the SMS carried. */
function forgotCode(string $typed): string
{
    $code = null;
    Log::shouldReceive('info')->once()->withArgs(function (string $message) use (&$code): bool {
        preg_match('/OtitBD code: (\d{6})/', $message, $match);
        $code = $match[1] ?? null;

        return true;
    });

    post(route('password.email'), ['login' => $typed])->assertRedirect(route('login.code'))->assertSessionHasNoErrors();

    return (string) $code;
}

describe('by email', function () {
    it('sends a one-time link to an account with that email, typed in any case', function () {
        $user = User::factory()->create(['email' => 'rahim@example.com', 'email_verified_at' => now()]);

        post(route('password.email'), ['login' => '  Rahim@Example.com '])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status');

        Notification::assertSentToTimes($user, ResetPasswordLink::class, 1);
    });

    it('says the same for an unknown email and sends nothing', function () {
        $known = User::factory()->create(['email' => 'rahim@example.com', 'email_verified_at' => now()]);
        post(route('password.email'), ['login' => 'rahim@example.com']);
        $knownStatus = session('status');

        post(route('password.email'), ['login' => 'nobody@example.com'])->assertSessionHasNoErrors();

        expect(session('status'))->toBe(str_replace('rahim@example.com', 'nobody@example.com', $knownStatus));
        Notification::assertSentToTimes($known, ResetPasswordLink::class, 1);
        Notification::assertCount(1);
    });

    it('sends at most one link a minute to the same address', function () {
        $user = User::factory()->create(['email' => 'rahim@example.com', 'email_verified_at' => now()]);

        post(route('password.email'), ['login' => 'rahim@example.com']);
        post(route('password.email'), ['login' => 'rahim@example.com'])->assertSessionHasErrors('login');

        Notification::assertSentToTimes($user, ResetPasswordLink::class, 1);
    });

    it('writes the email in Bangla with Bengali numerals', function () {
        $user = User::factory()->create(['email' => 'rahim@example.com', 'email_verified_at' => now()]);
        post(route('password.email'), ['login' => 'rahim@example.com']);

        Notification::assertSentTo($user, ResetPasswordLink::class, function (ResetPasswordLink $notification) use ($user): bool {
            app()->setLocale((string) $notification->locale);
            $mail = $notification->toMail($user);

            return $notification->locale === 'bn'
                && $mail->subject === __('auth.mail_reset_subject')
                && in_array('লিংকটি ৬০ মিনিট কাজ করবে।', $mail->outroLines, true)
                && str_contains((string) $mail->actionUrl, $notification->token);
        });
    });

    it('sets the new password, signs this device in and every other device out', function () {
        $user = User::factory()->create(['email' => 'rahim@example.com', 'email_verified_at' => now(), 'password' => 'old-secret-1', 'remember_token' => 'old-token']);
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        post(route('password.email'), ['login' => 'rahim@example.com']);
        $token = resetToken($user);

        get(route('password.reset', ['token' => $token, 'email' => 'rahim@example.com']))->assertOk()->assertSee('name="password"', false);
        post(route('password.update'), newPassword($user, $token))->assertRedirect(route('account.edit'))->assertSessionHasNoErrors();

        $user->refresh();
        assertAuthenticatedAs($user);
        expect(Hash::check('brand-new-secret', $user->password))->toBeTrue()
            ->and($user->remember_token)->not->toBe('old-token')
            ->and(DB::table('sessions')->where('id', 'other-device')->exists())->toBeFalse();
    });

    it('lets the link work only once', function () {
        $user = User::factory()->create(['email' => 'rahim@example.com', 'email_verified_at' => now()]);
        post(route('password.email'), ['login' => 'rahim@example.com']);
        $token = resetToken($user);

        post(route('password.update'), newPassword($user, $token))->assertSessionHasNoErrors();
        post(route('logout'));

        post(route('password.update'), newPassword($user, $token, 'another-secret'))
            ->assertRedirect(route('password.request'))->assertSessionHasErrors('login');
        assertGuest();
        expect(Hash::check('brand-new-secret', $user->fresh()->password))->toBeTrue();
    });

    it('refuses an expired link', function () {
        $user = User::factory()->create(['email' => 'rahim@example.com', 'email_verified_at' => now(), 'password' => 'old-secret-1']);
        post(route('password.email'), ['login' => 'rahim@example.com']);
        $token = resetToken($user);

        travel(61)->minutes();

        post(route('password.update'), newPassword($user, $token))->assertSessionHasErrors('login');
        assertGuest();
        expect(Hash::check('old-secret-1', $user->fresh()->password))->toBeTrue();
    });

    it('refuses a link used with another person\'s email', function () {
        $user = User::factory()->create(['email' => 'rahim@example.com', 'email_verified_at' => now()]);
        $other = User::factory()->create(['email' => 'karim@example.com', 'email_verified_at' => now(), 'password' => 'karim-secret']);
        post(route('password.email'), ['login' => 'rahim@example.com']);

        post(route('password.update'), newPassword($other, resetToken($user)))->assertSessionHasErrors('login');
        assertGuest();
        expect(Hash::check('karim-secret', $other->fresh()->password))->toBeTrue();
    });

    it('confirms an email that was never confirmed, since the link proves the inbox', function () {
        $user = User::factory()->create(['phone' => null, 'email' => 'rahim@example.com', 'email_verified_at' => null]);
        post(route('password.email'), ['login' => 'rahim@example.com']);

        post(route('password.update'), newPassword($user, resetToken($user)))->assertSessionHasNoErrors();

        expect($user->fresh()->email_verified_at)->not->toBeNull();
    });

    it('refuses a new password that is too short or typed differently', function () {
        $user = User::factory()->create(['email' => 'rahim@example.com', 'email_verified_at' => now(), 'password' => 'old-secret-1']);
        post(route('password.email'), ['login' => 'rahim@example.com']);
        $token = resetToken($user);

        post(route('password.update'), newPassword($user, $token, 'short'))->assertSessionHasErrors('password');
        post(route('password.update'), [...newPassword($user, $token), 'password_confirmation' => 'different-one'])->assertSessionHasErrors('password');

        expect(Hash::check('old-secret-1', $user->fresh()->password))->toBeTrue();
    });
});

describe('by phone', function () {
    it('sends an SMS code, then opens the password form without asking for the old one', function () {
        $user = User::factory()->create(['phone' => '+8801712345678', 'password' => 'old-secret-1']);

        $code = forgotCode('০১৭১২৩৪৫৬৭৮');
        post(route('login.verify'), ['code' => $code])->assertRedirect(route('account.edit').'#password');
        assertAuthenticatedAs($user);

        get(route('account.edit'))->assertOk()->assertDontSee('name="current_password"', false);
        put(route('account.password'), ['password' => 'brand-new-secret', 'password_confirmation' => 'brand-new-secret'])
            ->assertRedirect(route('account.edit'))->assertSessionHasNoErrors();

        expect(Hash::check('brand-new-secret', $user->fresh()->password))->toBeTrue();
    });

    it('asks for the current password again once the grace time after the code has passed', function () {
        $user = User::factory()->create(['phone' => '+8801712345678', 'password' => 'old-secret-1']);
        post(route('login.verify'), ['code' => forgotCode('01712345678')]);

        travel(AccountController::CODE_LOGIN_GRACE_MINUTES + 1)->minutes();

        get(route('account.edit'))->assertSee('name="current_password"', false);
        put(route('account.password'), ['password' => 'brand-new-secret', 'password_confirmation' => 'brand-new-secret'])
            ->assertSessionHasErrors('current_password');
        expect(Hash::check('old-secret-1', $user->fresh()->password))->toBeTrue();
    });

    it('asks for the current password after a password login', function () {
        $user = User::factory()->create(['phone' => '+8801712345678', 'password' => 'old-secret-1']);

        post(route('login.password.attempt'), ['login' => '01712345678', 'password' => 'old-secret-1']);
        assertAuthenticatedAs($user);

        put(route('account.password'), ['password' => 'brand-new-secret', 'password_confirmation' => 'brand-new-secret'])
            ->assertSessionHasErrors('current_password');
    });

    it('asks for the current password when signed in some other way', function () {
        $user = User::factory()->create(['password' => 'old-secret-1']);

        actingAs($user)->get(route('account.edit'))->assertSee('name="current_password"', false);
    });

    it('refuses something that is neither a phone number nor an email', function () {
        post(route('password.email'), ['login' => '12345'])->assertSessionHasErrors('login');
    });
});
