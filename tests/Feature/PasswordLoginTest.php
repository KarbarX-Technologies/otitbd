<?php

use App\Models\OtpCode;
use App\Models\SmsMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

describe('setting a password', function () {
    it('needs a signed-in person', function () {
        get(route('account.edit'))->assertRedirect(route('login'));
        put(route('account.password'), ['password' => 'a-long-secret', 'password_confirmation' => 'a-long-secret'])
            ->assertRedirect(route('login'));
    });

    it('lets someone who signed in by code set a first password without an old one', function () {
        $user = User::factory()->create(['phone' => '+8801711111111', 'password' => null]);

        actingAs($user)->get(route('account.edit'))->assertOk()->assertDontSee('name="current_password"', false);
        actingAs($user)->put(route('account.password'), ['password' => 'a-long-secret', 'password_confirmation' => 'a-long-secret'])
            ->assertRedirect(route('account.edit'))->assertSessionHasNoErrors();

        expect(Hash::check('a-long-secret', $user->fresh()->password))->toBeTrue();
    });

    it('asks for the current password before changing it', function () {
        $user = User::factory()->create(['password' => 'old-secret-1']);

        actingAs($user)->get(route('account.edit'))->assertSee('name="current_password"', false);
        actingAs($user)->put(route('account.password'), ['current_password' => 'wrong-one', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'])
            ->assertSessionHasErrors('current_password');
        expect(Hash::check('old-secret-1', $user->fresh()->password))->toBeTrue();

        actingAs($user)->put(route('account.password'), ['current_password' => 'old-secret-1', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'])
            ->assertSessionHasNoErrors();
        expect(Hash::check('new-secret-1', $user->fresh()->password))->toBeTrue();
    });

    it('refuses a password shorter than eight characters or not typed twice the same', function () {
        $user = User::factory()->create(['password' => null]);

        actingAs($user)->put(route('account.password'), ['password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        actingAs($user)->put(route('account.password'), ['password' => 'a-long-secret', 'password_confirmation' => 'different-one'])
            ->assertSessionHasErrors('password');

        expect($user->fresh()->password)->toBeNull();
    });

    it('signs out every other device but keeps this one signed in', function () {
        $user = User::factory()->create(['password' => null, 'remember_token' => 'old-token']);
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        actingAs($user)->put(route('account.password'), ['password' => 'a-long-secret', 'password_confirmation' => 'a-long-secret']);

        expect(DB::table('sessions')->where('id', 'other-device')->exists())->toBeFalse()
            ->and($user->fresh()->remember_token)->not->toBe('old-token');
        assertAuthenticatedAs($user);
    });
});

describe('signing in with a password', function () {
    it('asks for phone or email and a password, with no way to ask for a code', function () {
        get(route('login'))->assertOk()->assertSee('noindex', false)
            ->assertSee('name="login"', false)->assertSee('name="password"', false)
            ->assertSee(route('register'))->assertSee(route('password.request'));
        get(route('password.request'))->assertOk()->assertSee(route('login'));
        get('/login/password')->assertRedirect('/login');
    });

    it('never sends an SMS', function () {
        User::factory()->create(['phone' => '+8801712345679', 'password' => null]);

        post('/login', ['phone' => '01712345679'])->assertSessionHasErrors();
        post('/login', ['login' => '01712345679', 'password' => 'anything'])->assertSessionHasErrors('login');

        expect(OtpCode::count())->toBe(0)->and(SmsMessage::count())->toBe(0);
    });

    it('signs in with the phone and the right password, Bengali digits too', function () {
        $user = User::factory()->create(['phone' => '+8801712345679', 'password' => 'a-long-secret']);

        post(route('login.password.attempt'), ['login' => '০১৭১২৩৪৫৬৭৯', 'password' => 'a-long-secret'])
            ->assertRedirect(route('my.memorials'));

        assertAuthenticatedAs($user);
    });

    it('refuses a wrong password with the same words as an unknown number', function () {
        User::factory()->create(['phone' => '+8801712345679', 'password' => 'a-long-secret']);

        post(route('login.password.attempt'), ['login' => '01712345679', 'password' => 'not-it'])
            ->assertSessionHasErrors(['login' => __('auth.password_wrong')]);
        post(route('login.password.attempt'), ['login' => '01812345679', 'password' => 'not-it'])
            ->assertSessionHasErrors(['login' => __('auth.password_wrong')]);

        assertGuest();
    });

    it('refuses an account that has no password yet', function () {
        User::factory()->create(['phone' => '+8801712345679', 'password' => null]);

        post(route('login.password.attempt'), ['login' => '01712345679', 'password' => ''])->assertSessionHasErrors();
        post(route('login.password.attempt'), ['login' => '01712345679', 'password' => 'anything'])->assertSessionHasErrors('login');

        assertGuest();
    });

    it('stops guessing after five wrong tries, even with the right password', function () {
        User::factory()->create(['phone' => '+8801712345679', 'password' => 'a-long-secret']);

        foreach (range(1, 5) as $try) {
            post(route('login.password.attempt'), ['login' => '01712345679', 'password' => 'guess-'.$try]);
        }
        post(route('login.password.attempt'), ['login' => '01712345679', 'password' => 'a-long-secret'])
            ->assertSessionHasErrors('login');

        assertGuest();
    });

    it('does not show the password form to someone signed in', function () {
        actingAs(User::factory()->create())->get(route('login'))->assertRedirect();
    });
});
