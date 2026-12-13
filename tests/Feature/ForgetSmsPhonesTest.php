<?php

use App\Models\SmsMessage;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

beforeEach(fn () => travelTo('2026-06-15 12:00:00'));

function smsSentAt(string $time): SmsMessage
{
    return SmsMessage::query()->create(['phone' => '+8801711000000', 'event' => 'otp', 'status' => 'sent', 'cost_paisa' => 35, 'created_at' => $time]);
}

it('forgets the phone number after 90 days but keeps the record and its cost', function () {
    $old = smsSentAt('2026-03-16 11:59:59');
    $recent = smsSentAt('2026-03-17 12:00:00');

    artisan('otitbd:forget-sms-phones')->assertSuccessful();

    expect($old->refresh()->phone)->toBeNull()
        ->and($old->cost_paisa)->toBe(35)
        ->and($recent->refresh()->phone)->toBe('+8801711000000')
        ->and((int) SmsMessage::query()->sum('cost_paisa'))->toBe(70);
});

it('is scheduled to run every day', function () {
    artisan('schedule:list')->expectsOutputToContain('otitbd:forget-sms-phones')->assertSuccessful();
});

it('shows a forgotten number in the admin SMS log without breaking', function () {
    SmsMessage::query()->create(['phone' => null, 'event' => 'otp', 'status' => 'sent', 'cost_paisa' => 35, 'created_at' => '2026-01-01 00:00:00']);
    actingAs(User::factory()->create(['is_admin' => true]));

    get(route('admin.sms-log'))->assertOk()->assertSeeText(__('admin.phone_forgotten'));
});
