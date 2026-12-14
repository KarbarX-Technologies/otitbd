<?php

use App\Http\Controllers\MemorialMessageController;
use App\Livewire\MessageModeration;
use App\Models\Memorial;
use App\Models\MemorialMessage;
use App\Models\User;
use App\Notifications\MessageWaiting;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(fn () => RateLimiter::clear('memorial-message:127.0.0.1'));

/**
 * @param  array<string, string>  $fields
 * @return TestResponse<Response>
 */
function leaveMessage(Memorial $memorial, array $fields = []): TestResponse
{
    return post(route('memorials.messages.store', $memorial), $fields + [
        'author_name' => 'করিম উদ্দিন',
        'body' => 'আপনার কথা সবসময় মনে পড়ে।',
    ]);
}

describe('a visitor leaves a message', function () {
    it('keeps it waiting, out of sight, until the family approves it', function () {
        $memorial = Memorial::factory()->create();

        leaveMessage($memorial)
            ->assertRedirect(route('memorials.show', $memorial).'#messages')
            ->assertSessionHas('message_sent');

        $message = MemorialMessage::query()->sole();
        expect($message->memorial_id)->toBe($memorial->id)
            ->and($message->approved_at)->toBeNull()
            ->and($message->user_id)->toBeNull();

        get(route('memorials.show', $memorial))->assertOk()->assertDontSee('আপনার কথা সবসময় মনে পড়ে।');
    });

    it('shows approved messages, escaped, and never waiting ones', function () {
        $memorial = Memorial::factory()->create();
        MemorialMessage::factory()->approved()->for($memorial)->create(['body' => '<script>alert(1)</script> শান্তিতে থাকুন']);
        MemorialMessage::factory()->for($memorial)->create(['body' => 'এখনো অপেক্ষায়']);

        get(route('memorials.show', $memorial))
            ->assertOk()
            ->assertSee('শান্তিতে থাকুন')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('এখনো অপেক্ষায়');
    });

    it('needs a name and some words', function () {
        $memorial = Memorial::factory()->create();

        leaveMessage($memorial, ['author_name' => '', 'body' => str_repeat('ক', 1001)])
            ->assertSessionHasErrors(['author_name', 'body']);

        expect(MemorialMessage::query()->count())->toBe(0);
    });

    it('cannot write on a page the visitor may not open', function () {
        $family = Memorial::factory()->familyOnly()->create();
        $link = Memorial::factory()->linkOnly()->create();
        $living = Memorial::factory()->living()->create();

        leaveMessage($family)->assertNotFound();
        leaveMessage($link)->assertNotFound();
        leaveMessage($link, ['key' => 'wrong'])->assertNotFound();
        leaveMessage($living)->assertNotFound();

        expect(MemorialMessage::query()->count())->toBe(0);
    });

    it('can write on a link-only page with its key, and is sent back with the key', function () {
        $link = Memorial::factory()->linkOnly()->create();

        leaveMessage($link, ['key' => $link->link_token])
            ->assertRedirect(route('memorials.show', [$link, 'key' => $link->link_token]).'#messages');

        expect(MemorialMessage::query()->count())->toBe(1);
    });

    it('keeps nothing from a bot that fills the hidden field', function () {
        leaveMessage(Memorial::factory()->create(), ['website' => 'https://spam.example'])
            ->assertSessionHas('message_sent');

        expect(MemorialMessage::query()->count())->toBe(0);
    });

    it('limits how many messages one address sends in an hour', function () {
        $memorial = Memorial::factory()->create();

        foreach (range(1, MemorialMessageController::PER_HOUR) as $ignored) {
            leaveMessage($memorial)->assertSessionHasNoErrors();
        }
        leaveMessage($memorial)->assertSessionHasErrors('body');

        expect(MemorialMessage::query()->count())->toBe(MemorialMessageController::PER_HOUR);
    });

    it('remembers who wrote it when they are signed in', function () {
        $user = User::factory()->create();
        actingAs($user);

        leaveMessage(Memorial::factory()->create());

        expect(MemorialMessage::query()->sole()->user_id)->toBe($user->id);
    });
});

describe('the family approves', function () {
    it('lets the owner approve and delete on their edit page', function () {
        $owner = User::factory()->create();
        $memorial = Memorial::factory()->create(['owner_id' => $owner->id]);
        $keep = MemorialMessage::factory()->for($memorial)->create(['body' => 'রাখার মতো কথা']);
        $drop = MemorialMessage::factory()->for($memorial)->create(['body' => 'মুছে ফেলার কথা']);
        actingAs($owner);

        get(route('memorials.edit', $memorial))->assertOk()->assertSee('রাখার মতো কথা');

        Livewire::test(MessageModeration::class, ['memorial' => $memorial])
            ->call('approve', $keep->id)
            ->call('remove', $drop->id);

        expect($keep->fresh()?->approved_at)->not->toBeNull()
            ->and($drop->fresh())->toBeNull();

        get(route('memorials.show', $memorial))->assertSee('রাখার মতো কথা')->assertDontSee('মুছে ফেলার কথা');
    });

    it('does not let anyone else approve or delete', function () {
        $memorial = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
        $message = MemorialMessage::factory()->for($memorial)->create();

        actingAs(User::factory()->create());
        Livewire::test(MessageModeration::class, ['memorial' => $memorial])->assertForbidden();

        // Not even an admin: on a page with an owner, the family decides.
        actingAs(User::factory()->create(['is_admin' => true]));
        Livewire::test(MessageModeration::class, ['memorial' => $memorial])->assertForbidden();

        expect($message->fresh()?->approved_at)->toBeNull();
    });

    it('cannot approve a message that belongs to another page', function () {
        $owner = User::factory()->create();
        $mine = Memorial::factory()->create(['owner_id' => $owner->id]);
        $other = MemorialMessage::factory()->create();
        actingAs($owner);

        Livewire::test(MessageModeration::class, ['memorial' => $mine])
            ->call('approve', $other->id)
            ->call('remove', $other->id);

        expect($other->fresh())->not->toBeNull()
            ->and($other->fresh()?->approved_at)->toBeNull();
    });

    it('shows the owner how many messages are waiting', function () {
        $owner = User::factory()->create();
        $memorial = Memorial::factory()->create(['owner_id' => $owner->id]);
        MemorialMessage::factory()->count(2)->for($memorial)->create();
        MemorialMessage::factory()->approved()->for($memorial)->create();
        actingAs($owner);

        get(route('my.memorials'))->assertOk()->assertSee('২ টি লেখা অপেক্ষায়');
    });
});

describe('a page with no owner', function () {
    it('lets an admin approve its messages, and nobody else', function () {
        $memorial = Memorial::factory()->notable()->create();
        $message = MemorialMessage::factory()->for($memorial)->create(['body' => 'বরেণ্যের জন্য কথা']);

        actingAs(User::factory()->create());
        Livewire::test(MessageModeration::class, ['memorial' => $memorial])->assertForbidden();

        actingAs(User::factory()->create(['is_admin' => true]));
        get(route('admin.memorials.edit', $memorial))->assertOk()->assertSee('বরেণ্যের জন্য কথা');
        Livewire::test(MessageModeration::class, ['memorial' => $memorial])->call('approve', $message->id);

        expect($message->fresh()?->approved_at)->not->toBeNull();
    });
});

describe('the owner is told by email', function () {
    beforeEach(fn () => Notification::fake());

    it('emails the owner once, for the first waiting message, without its words', function () {
        $owner = User::factory()->create(['email' => 'family@example.com', 'email_verified_at' => now()]);
        $memorial = Memorial::factory()->for($owner, 'owner')->create();

        leaveMessage($memorial);

        Notification::assertSentTo($owner, MessageWaiting::class, function (MessageWaiting $notification) use ($owner, $memorial) {
            $mail = $notification->toMail($owner);
            $text = $mail->subject.' '.implode(' ', $mail->introLines);

            return $notification->memorial->is($memorial)
                && $mail->actionUrl === route('memorials.edit', $memorial)
                && ! str_contains($text, 'আপনার কথা সবসময় মনে পড়ে।');
        });
        Notification::assertSentToTimes($owner, MessageWaiting::class, 1);
    });

    it('sends nothing more while a message is still waiting', function () {
        $owner = User::factory()->create(['email' => 'family@example.com', 'email_verified_at' => now()]);
        $memorial = Memorial::factory()->for($owner, 'owner')->create();
        MemorialMessage::factory()->for($memorial)->create();

        leaveMessage($memorial);

        Notification::assertNothingSent();
    });

    it('emails again once the owner has dealt with every waiting message', function () {
        $owner = User::factory()->create(['email' => 'family@example.com', 'email_verified_at' => now()]);
        $memorial = Memorial::factory()->for($owner, 'owner')->create();
        MemorialMessage::factory()->approved()->for($memorial)->create();

        leaveMessage($memorial);

        Notification::assertSentToTimes($owner, MessageWaiting::class, 1);
    });

    it('sends nothing when the owner has no confirmed email', function () {
        $owner = User::factory()->create(['email' => 'family@example.com', 'email_verified_at' => null]);
        $memorial = Memorial::factory()->for($owner, 'owner')->create();

        leaveMessage($memorial);

        Notification::assertNothingSent();
    });

    it('sends nothing when the page has no owner', function () {
        leaveMessage(Memorial::factory()->create());

        Notification::assertNothingSent();
    });
});
