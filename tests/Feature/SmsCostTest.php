<?php

use App\Models\SmsMessage;
use App\Support\SmsSender;

use function Pest\Laravel\get;

it('records each SMS at the rate set in SMS_COST_PAISA', function () {
    config(['services.sms.cost_paisa' => 35]);

    SmsSender::send('+8801711000000', 'code', 'otp');
    SmsSender::send('+8801711000000', 'code', 'otp');

    expect(SmsMessage::query()->pluck('cost_paisa')->all())->toBe([35, 35]);
});

it('counts a missing or negative rate as nothing', function (mixed $rate) {
    config(['services.sms.cost_paisa' => $rate]);

    SmsSender::send('+8801711000000', 'code', 'otp');

    expect(SmsMessage::sole()->cost_paisa)->toBe(0);
})->with([null, -5]);

it('adds SMS sent at the rate to the public ledger', function () {
    config(['services.sms.cost_paisa' => 35]);
    SmsSender::send('+8801711000000', 'code', 'otp');
    SmsSender::send('+8801711000000', 'code', 'otp');

    get(route('ledger'))->assertViewHas('rows', function (array $rows): bool {
        $rows = array_column($rows, null, 'key');

        return $rows['sms']['year'] === 70 && $rows['sms']['all'] === 70;
    });
});
