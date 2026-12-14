<?php

use App\Models\User;
use App\Notifications\ConfirmNewEmail;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

beforeEach(fn () => Notification::fake());

/** The link in the confirmation sent to this new address. */
function newEmailLink(User $user, string $email): string
{
    $url = null;
    Notification::assertSentOnDemand(ConfirmNewEmail::class, function (ConfirmNewEmail $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$url): bool {
        $url = $notification->toMail($notifiable)->actionUrl;

        return $notifiable->routes['mail'] === $email;
    });

    return (string) $url;
}

/** Ask for a code for a new phone on the account page, and return the code the SMS carried. */
function accountPhoneCode(User $user, string $typed): string
{
    $code = null;
    Log::shouldReceive('info')->once()->withArgs(function (string $message) use (&$code): bool {
        preg_match('/OtitBD code: (\d{6})/', $message, $match);
        $code = $match[1] ?? null;

        return true;
    });

    actingAs($user)->post(route('account.phone'), ['phone' => $typed])->assertRedirect(route('account.edit'))->assertSessionHasNoErrors();

    return (string) $code;
}

describe('adding an email', function () {
    it('needs a signed-in person', function () {
        post(route('account.email'), ['email' => 'a@example.com'])->assertRedirect(route('login'));
    });

    it('sends a link to the new address and saves nothing until it is clicked', function () {
        $user = User::factory()->create();

        actingAs($user)->post(route('account.email'), ['email' => ' Rahim@Example.com'])->assertRedirect(route('account.edit'))->assertSessionHasNoErrors();

        expect($user->fresh()->email)->toBeNull();
        $link = newEmailLink($user, 'rahim@example.com');

        get($link)->assertRedirect(route('account.edit'));

        $user->refresh();
        expect($user->email)->toBe('rahim@example.com')->and($user->email_verified_at)->not->toBeNull();
    });

    it('shows the email and phone on the account page', function () {
        $user = User::factory()->create(['phone' => '+8801712345678', 'email' => 'rahim@example.com', 'email_verified_at' => now()]);

        actingAs($user)->get(route('account.edit'))->assertSee('rahim@example.com')->assertSee('০১৭১২৩৪৫৬৭৮');
    });

    it('refuses an address that another confirmed account uses, and sends nothing', function () {
        User::factory()->create(['email' => 'rahim@example.com', 'email_verified_at' => now()]);
        $user = User::factory()->create();

        actingAs($user)->post(route('account.email'), ['email' => 'rahim@example.com'])->assertSessionHasErrors('email');

        Notification::assertNothingSent();
    });

    it('takes the address from an account whose link was never clicked', function () {
        $squatter = User::factory()->create(['phone' => null, 'email' => 'rahim@example.com']);
        $user = User::factory()->create();

        actingAs($user)->post(route('account.email'), ['email' => 'rahim@example.com']);
        get(newEmailLink($user, 'rahim@example.com'));

        expect($user->fresh()->email)->toBe('rahim@example.com')
            ->and(User::find($squatter->id))->toBeNull();
    });

    it('refuses a changed link, or one for another person', function () {
        $user = User::factory()->create();
        $other = User::factory()->create();
        actingAs($user)->post(route('account.email'), ['email' => 'rahim@example.com']);
        $link = newEmailLink($user, 'rahim@example.com');

        get(str_replace('rahim%40example.com', 'evil%40example.com', $link))->assertRedirect(route('account.edit'))->assertSessionHasErrors('email');
        get(str_replace('/'.$user->id.'?', '/'.$other->id.'?', $link))->assertSessionHasErrors('email');

        expect($user->fresh()->email)->toBeNull()->and($other->fresh()->email)->toBeNull();
    });

    it('refuses an old link once the email has changed again, or after an hour', function () {
        $user = User::factory()->create();
        actingAs($user)->post(route('account.email'), ['email' => 'first@example.com']);
        $first = newEmailLink($user, 'first@example.com');
        travel(61)->seconds();
        actingAs($user)->post(route('account.email'), ['email' => 'second@example.com']);
        get(newEmailLink($user, 'second@example.com'));

        get($first)->assertSessionHasErrors('email');
        expect($user->fresh()->email)->toBe('second@example.com');

        travel(61)->seconds();
        actingAs($user)->post(route('account.email'), ['email' => 'third@example.com']);
        $third = newEmailLink($user, 'third@example.com');
        travel(61)->minutes();
        get($third)->assertSessionHasErrors('email');
        expect($user->fresh()->email)->toBe('second@example.com');
    });

    it('sends one email a minute', function () {
        $user = User::factory()->create();

        actingAs($user)->post(route('account.email'), ['email' => 'rahim@example.com'])->assertSessionHasNoErrors();
        actingAs($user)->post(route('account.email'), ['email' => 'rahim@example.com'])->assertSessionHasErrors('email');
    });
});

describe('adding a phone', function () {
    it('needs a signed-in person', function () {
        post(route('account.phone'), ['phone' => '01712345678'])->assertRedirect(route('login'));
    });

    it('saves the phone only after the right code, typed in Bengali digits too', function () {
        $user = User::factory()->create(['phone' => null, 'phone_verified_at' => null, 'email' => 'rahim@example.com', 'email_verified_at' => now()]);
        $code = accountPhoneCode($user, '০১৭১২৩৪৫৬৭৮');

        actingAs($user)->get(route('account.edit'))->assertSee('name="code"', false);
        actingAs($user)->post(route('account.phone.verify'), ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        expect($user->fresh()->phone)->toBeNull();

        actingAs($user)->post(route('account.phone.verify'), ['code' => $code])->assertRedirect(route('account.edit'))->assertSessionHasNoErrors();

        $user->refresh();
        expect($user->phone)->toBe('+8801712345678')->and($user->phone_verified_at)->not->toBeNull();
    });

    it('refuses a number that has its own account, and sends no SMS', function () {
        User::factory()->create(['phone' => '+8801712345678']);
        $user = User::factory()->create(['phone' => null]);
        Log::shouldReceive('info')->never();

        actingAs($user)->post(route('account.phone'), ['phone' => '01712345678'])->assertSessionHasErrors(['phone' => __('account.phone_taken')]);
    });

    it('refuses a number that is not a Bangladesh mobile', function () {
        actingAs(User::factory()->create())->post(route('account.phone'), ['phone' => '12345'])->assertSessionHasErrors('phone');
    });

    it('asks for a number first when no code was sent', function () {
        actingAs(User::factory()->create(['phone' => null]))->post(route('account.phone.verify'), ['code' => '123456'])
            ->assertRedirect(route('account.edit'))->assertSessionHasErrors('phone');
    });
});
