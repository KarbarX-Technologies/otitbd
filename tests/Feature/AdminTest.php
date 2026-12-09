<?php

use App\Actions\IssueOtp;
use App\Actions\VerifyOtp;
use App\Models\Memorial;
use App\Models\OtpCode;
use App\Models\SmsMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;

dataset('admin pages', ['admin.dashboard', 'admin.users.index', 'admin.otp', 'admin.sms-log']);

function admin(): User
{
    return User::factory()->create(['is_admin' => true]);
}

describe('who can enter', function () {
    it('sends a guest to the login page', function (string $route) {
        get(route($route))->assertRedirect(route('login'));
    })->with('admin pages');

    it('refuses a signed-in user who is not an admin', function (string $route) {
        actingAs(User::factory()->create())->get(route($route))->assertForbidden();
    })->with('admin pages');

    it('opens for an admin, hidden from search engines', function (string $route) {
        actingAs(admin())->get(route($route))->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
    })->with('admin pages');

    it('shows the admin link in the header to admins only', function () {
        actingAs(User::factory()->create())->get(route('home'))->assertDontSee(route('admin.dashboard'));
        actingAs(admin())->get(route('home'))->assertSee(route('admin.dashboard'));
    });
});

describe('making an admin', function () {
    it('makes a number an admin, creating the account if needed', function () {
        artisan('otitbd:admin', ['phone' => '০১৭১২৩৪৫৬৭৮'])->assertSuccessful();

        expect(User::query()->where('phone', '+8801712345678')->sole()->is_admin)->toBeTrue();
    });

    it('takes admin away', function () {
        $user = admin();

        artisan('otitbd:admin', ['phone' => $user->phone, '--revoke' => true])->assertSuccessful();

        expect($user->fresh()?->is_admin)->toBeFalse();
    });

    it('refuses a number that is not a Bangladesh mobile', function () {
        artisan('otitbd:admin', ['phone' => '12345'])->assertFailed();

        expect(User::query()->count())->toBe(0);
    });

    it('cannot be made from a form: is_admin is not fillable', function () {
        $user = User::query()->create(['phone' => '+8801712345678', 'is_admin' => true]);

        expect($user->fresh()?->is_admin)->toBeFalse();
    });
});

describe('deleting a user', function () {
    it('keeps their memorial pages, with no owner', function () {
        $user = User::factory()->create();
        $memorial = Memorial::factory()->create(['owner_id' => $user->id]);

        actingAs(admin())->delete(route('admin.users.destroy', $user))->assertRedirect(route('admin.users.index'));

        assertDatabaseMissing('users', ['id' => $user->id]);
        expect($memorial->fresh()?->owner_id)->toBeNull();
    });

    it('removes their codes and signs them out everywhere', function () {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        OtpCode::query()->create(['phone' => $user->phone, 'code_hash' => 'x', 'expires_at' => now()]);
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        actingAs(admin())->delete(route('admin.users.destroy', $user));

        assertDatabaseMissing('otp_codes', ['phone' => $user->phone]);
        assertDatabaseMissing('sessions', ['id' => 'abc']);
    });

    it('will not let an admin delete themselves', function () {
        $admin = admin();

        actingAs($admin)->from(route('admin.users.index'))->delete(route('admin.users.destroy', $admin));

        assertDatabaseHas('users', ['id' => $admin->id]);
    });

    it('is refused to anyone who is not an admin', function () {
        $user = User::factory()->create();

        actingAs(User::factory()->create())->delete(route('admin.users.destroy', $user))->assertForbidden();
        delete(route('admin.users.destroy', $user));

        assertDatabaseHas('users', ['id' => $user->id]);
    });
});

describe('the user list', function () {
    it('finds a user by the number as people type it', function () {
        User::factory()->create(['phone' => '+8801712345678']);
        User::factory()->create(['phone' => '+8801812345678']);

        actingAs(admin())->get(route('admin.users.index', ['q' => '01712-345678']))
            ->assertSee('০১৭১২৩৪৫৬৭৮')->assertDontSee('০১৮১২৩৪৫৬৭৮');
    });
});

describe('the OTP log', function () {
    it('never stores a readable code on the live site', function () {
        app(IssueOtp::class)->handle('+8801712345678', '127.0.0.1');

        expect(OtpCode::sole()->code_encrypted)->toBeNull()
            ->and(OtpCode::sole()->readableCode())->toBeNull();
        actingAs(admin())->get(route('admin.otp'))->assertDontSee('<th scope="col">'.__('admin.col.code').'</th>', false);
    });

    it('shows the code on a developer machine only', function () {
        app()['env'] = 'local';
        app(IssueOtp::class)->handle('+8801712345678', '127.0.0.1');
        $code = OtpCode::sole()->readableCode();

        expect($code)->toMatch('/^\d{6}$/')
            ->and(app(VerifyOtp::class)->handle('+8801712345678', (string) $code))->toBeTrue();
        actingAs(admin())->get(route('admin.otp'))->assertSee($code);
    });

    it('shows each code\'s state', function () {
        $otp = fn (array $state) => OtpCode::query()->create(['phone' => '+8801712345678', 'code_hash' => 'x', 'expires_at' => now()->addMinute(), ...$state]);
        $otp(['consumed_at' => now()]);
        $otp(['attempts' => VerifyOtp::MAX_ATTEMPTS]);
        $otp(['expires_at' => now()->subMinute()]);
        $otp([]);

        expect(OtpCode::query()->orderBy('id')->get()->map->status()->all())->toBe(['used', 'locked', 'expired', 'waiting']);
    });
});

describe('the overview', function () {
    it('adds up this month\'s SMS cost in taka', function () {
        SmsMessage::query()->create(['phone' => '+8801712345678', 'event' => 'otp', 'status' => 'sent', 'cost_paisa' => 35]);
        SmsMessage::query()->create(['phone' => '+8801712345678', 'event' => 'otp', 'status' => 'sent', 'cost_paisa' => 40]);

        actingAs(admin())->get(route('admin.dashboard'))->assertSee('৳০.৭৫');
    });
});
