<?php

use App\Livewire\Admin\MessageQueue;
use App\Models\Memorial;
use App\Models\MemorialMessage;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * A message on a বরেণ্য page, which no family looks after.
 *
 * @param  array<string, mixed>  $state
 */
function notableMessage(array $state = []): MemorialMessage
{
    return MemorialMessage::factory()->for(Memorial::factory()->notable())->create($state);
}

/**
 * A message on a page a family owns.
 *
 * @param  array<string, mixed>  $state
 */
function familyMessage(array $state = []): MemorialMessage
{
    return MemorialMessage::factory()
        ->for(Memorial::factory()->familyOnly()->create(['owner_id' => User::factory()->create()->id]))
        ->create($state);
}

it('is for admins only', function () {
    get(route('admin.messages'))->assertRedirect(route('login'));

    actingAs(User::factory()->create());
    get(route('admin.messages'))->assertForbidden();
    Livewire::test(MessageQueue::class)->assertForbidden();
});

it('lists waiting messages on pages with no owner, never a family\'s', function () {
    notableMessage(['body' => 'বরেণ্য পাতায় লেখা']);
    familyMessage(['body' => 'পরিবারের পাতায় লেখা']);
    actingAs(User::factory()->create(['is_admin' => true]));

    get(route('admin.messages'))->assertOk()
        ->assertSee('বরেণ্য পাতায় লেখা')
        ->assertDontSee('পরিবারের পাতায় লেখা');
});

it('approves and deletes', function () {
    $waiting = notableMessage();
    $shown = notableMessage(['approved_at' => now()]);
    actingAs(User::factory()->create(['is_admin' => true]));

    Livewire::test(MessageQueue::class)
        ->call('approve', $waiting->id)
        ->call('remove', $shown->id);

    expect($waiting->fresh()?->approved_at)->not->toBeNull()
        ->and($shown->fresh())->toBeNull();
});

it('leaves a family\'s message alone, even when asked by its id', function () {
    $message = familyMessage();
    actingAs(User::factory()->create(['is_admin' => true]));

    Livewire::test(MessageQueue::class)
        ->call('approve', $message->id)
        ->call('remove', $message->id);

    expect($message->fresh()?->approved_at)->toBeNull();
});

it('shows how many are waiting in the menu and on the dashboard', function () {
    notableMessage();
    notableMessage();
    notableMessage(['approved_at' => now()]);
    familyMessage();
    actingAs(User::factory()->create(['is_admin' => true]));

    get(route('admin.dashboard'))->assertOk()
        ->assertSee('২টি বার্তা অনুমতির অপেক্ষায়')
        ->assertSee('২<span class="sr-only">', false);
});

it('says nothing on the dashboard when none are waiting', function () {
    actingAs(User::factory()->create(['is_admin' => true]));

    get(route('admin.dashboard'))->assertOk()->assertDontSee(route('admin.messages').'" class="self-start', false);
});
