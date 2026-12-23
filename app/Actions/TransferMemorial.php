<?php

namespace App\Actions;

use App\Enums\MemberStatus;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Models\Memorial;
use App\Models\MemorialTransfer;
use App\Models\User;
use App\Notifications\PageMoved;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Give a page to another person, or to nobody. The only place an existing page's owner
 * changes. The old owner stays as a family member (never the person the page is about),
 * the new one stops being a plain member, every other request on the page ends, and the
 * change is written down. False when the owner would stay the same.
 *
 * The caller checks who may ask for it.
 */
class TransferMemorial
{
    public function handle(Memorial $memorial, ?User $to, TransferKind $kind, ?User $by, ?string $reason = null, ?MemorialTransfer $asked = null): bool
    {
        return DB::transaction(function () use ($memorial, $to, $kind, $by, $reason, $asked): bool {
            $page = Memorial::query()->lockForUpdate()->findOrFail($memorial->id);
            $from = $page->owner;
            if ($from?->id === $to?->id) {
                return false;
            }

            $page->update(['owner_id' => $to?->id]);

            if ($to !== null) {
                $this->stopBeingMember($page, $to);
            }
            if ($from !== null && $from->id !== $page->subject_user_id) {
                $page->members()->updateOrCreate(['user_id' => $from->id], [
                    // An account's name may be longer than a member's.
                    'name' => $from->name === null ? null : Str::substr($from->name, 0, 80),
                    'status' => MemberStatus::Active,
                    'decided_by' => $by?->id,
                    'decided_at' => now(),
                ]);
            }

            $decided = [
                'from_user_id' => $from?->id,
                'to_user_id' => $to?->id,
                'to_phone' => null,
                'status' => TransferStatus::Accepted,
                'decided_by' => $by?->id,
                'decided_at' => now(),
            ];
            if ($asked !== null) {
                $asked->update($decided);
            } else {
                $asked = $page->transfers()->create($decided + ['kind' => $kind, 'reason' => $reason]);
            }

            $page->transfers()->where('status', TransferStatus::Pending)->whereKeyNot($asked->id)
                ->update(['status' => TransferStatus::Cancelled, 'to_phone' => null, 'decided_at' => now()]);

            // The caller's copy, so what it checks next is true.
            $memorial->setAttribute('owner_id', $to?->id);
            $memorial->syncOriginalAttribute('owner_id');
            $memorial->unsetRelation('owner');

            if ($from !== null && in_array($kind, [TransferKind::Admin, TransferKind::Request], true)
                && $from->email !== null && $from->email_verified_at !== null) {
                DB::afterCommit(fn () => $from->notify((new PageMoved)->locale(app()->getLocale())));
            }

            return true;
        });
    }

    /** The owner has no member row. Their name moves to the account when that has none. */
    private function stopBeingMember(Memorial $page, User $to): void
    {
        $member = $page->members()->where('user_id', $to->id)->first();
        if ($member === null) {
            return;
        }

        if (blank($to->name) && filled($member->name)) {
            $to->update(['name' => $member->name]);
        }
        $member->delete();
    }
}
