<?php

use App\Livewire\Admin\IntegrationsForm;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\User;
use App\Support\Settings;
use App\Support\SmsSender;
use Livewire\Livewire;
use Xenon\LaravelBDSms\Facades\SMS;
use Xenon\LaravelBDSms\Sender;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

function signInAsIntegrationsAdmin(): void
{
    actingAs(User::factory()->create(['is_admin' => true]));
}

/**
 * A gateway that answers as told, one answer per message in turn, so no real SMS is ever
 * sent from the tests.
 *
 * @param  list<bool|null>  $answers
 */
function fakeGateway(array $answers = [true], ?Throwable $throws = null): void
{
    $gateway = Mockery::mock(Xenon\LaravelBDSms\SMS::class);
    $gateway->shouldReceive('shoot')->andReturnUsing(function () use (&$answers, $throws) {
        if ($throws !== null) {
            throw $throws;
        }
        Sender::getInstance()->setAcceptance(array_shift($answers));

        return '{}';
    });
    SMS::shouldReceive('via')->andReturn($gateway);
}

function useBulkSmsBd(int $costPaisa = 35): void
{
    Settings::set('sms.provider', 'BulkSmsBD');
    Settings::setSecret('sms.credentials', '{"api_key":"k","senderid":"s"}');
    Settings::set('sms.cost_paisa', $costPaisa);
}

describe('the admin page', function () {
    it('saves the gateway with its credentials encrypted, and never shows them back', function () {
        signInAsIntegrationsAdmin();

        Livewire::test(IntegrationsForm::class)
            ->set('provider', 'BulkSmsBD')
            ->set('credentials', '{"api_key": "secret-key-123", "senderid": "OtitBD"}')
            ->set('costPaisa', '৩৫')
            ->set('dailyCap', '500')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.integrations'));

        expect(Setting::query()->find('sms.credentials')->value)->not->toContain('secret-key-123')
            ->and(SmsSender::credentials())->toBe(['api_key' => 'secret-key-123', 'senderid' => 'OtitBD'])
            ->and(SmsSender::provider())->toBe('BulkSmsBD')
            ->and(SmsSender::costPaisa())->toBe(35)
            ->and(Settings::int('sms.daily_cap'))->toBe(500);

        get(route('admin.integrations'))->assertOk()->assertDontSee('secret-key-123')->assertSee(__('admin.integrations.credentials_saved'));
        Livewire::test(IntegrationsForm::class)->assertSet('credentials', '');
    });

    it('keeps the saved credentials when the box is left empty', function () {
        signInAsIntegrationsAdmin();
        useBulkSmsBd();

        Livewire::test(IntegrationsForm::class)->set('costPaisa', '40')->call('save')->assertHasNoErrors();

        expect(SmsSender::credentials())->toBe(['api_key' => 'k', 'senderid' => 's'])->and(SmsSender::costPaisa())->toBe(40);
    });

    it('rejects an unknown gateway, bad JSON and out-of-range numbers', function (string $field, string $value) {
        signInAsIntegrationsAdmin();

        Livewire::test(IntegrationsForm::class)->set($field, $value)->call('save')->assertHasErrors([$field]);

        expect(Setting::query()->count())->toBe(0);
    })->with([
        ['provider', 'Twilio'],
        ['credentials', 'not json'],
        ['credentials', '["a", "b"]'],
        ['costPaisa', '-1'],
        ['dailyCap', 'lots'],
    ]);

    it('keeps everyone but admins out', function () {
        get(route('admin.integrations'))->assertRedirect(route('login'));

        actingAs(User::factory()->create());
        get(route('admin.integrations'))->assertForbidden();
        Livewire::test(IntegrationsForm::class)->assertForbidden();
    });

    it('sends a test SMS through the saved gateway', function () {
        signInAsIntegrationsAdmin();
        useBulkSmsBd();
        fakeGateway();

        Livewire::test(IntegrationsForm::class)->set('testPhone', '০১৭১১০০০০০০')->call('sendTest')->assertHasNoErrors();

        expect(SmsMessage::sole()->only(['phone', 'event', 'status', 'cost_paisa']))
            ->toBe(['phone' => '+8801711000000', 'event' => 'test', 'status' => 'sent', 'cost_paisa' => 35]);
    });
});

describe('sending', function () {
    it('counts the cost only when the gateway accepts, and the ledger adds it up', function () {
        useBulkSmsBd(35);
        fakeGateway([true, true, false]);
        SmsSender::send('+8801711000000', 'code', 'otp');
        SmsSender::send('+8801711000000', 'code', 'otp');
        SmsSender::send('+8801711000000', 'code', 'otp');

        expect(SmsMessage::query()->orderBy('id')->pluck('status')->all())->toBe(['sent', 'sent', 'failed']);
        get(route('ledger'))->assertViewHas('rows', function (array $rows): bool {
            $rows = array_column($rows, null, 'key');

            return $rows['sms']['all'] === 70;
        });
    });

    it('records a gateway error as failed, at no cost', function () {
        useBulkSmsBd();
        fakeGateway(throws: new RuntimeException('Connection timed out'));

        try {
            SmsSender::send('+8801711000000', 'code', 'otp');
        } catch (RuntimeException) {
            // The sync queue rethrows; on the live site the job would try again.
        }

        $sms = SmsMessage::sole();
        expect($sms->status)->toBe('failed')->and($sms->error)->toBe('Connection timed out')->and($sms->cost_paisa)->toBe(0);
    });

    it('stops sending when the daily cap is reached', function () {
        Settings::set('sms.daily_cap', 2);
        SmsSender::send('+8801711000000', 'code', 'otp');
        expect(SmsSender::available())->toBeTrue();

        SmsSender::send('+8801711000000', 'code', 'otp');
        expect(SmsSender::available())->toBeFalse();
    });

    it('refuses the log gateway and missing credentials on the live site', function () {
        app()->detectEnvironment(fn (): string => 'production');
        expect(SmsSender::available())->toBeFalse();

        Settings::set('sms.provider', 'BulkSmsBD');
        expect(SmsSender::available())->toBeFalse();

        Settings::setSecret('sms.credentials', '{"api_key":"k","senderid":"s"}');
        expect(SmsSender::available())->toBeTrue();
    });
});
