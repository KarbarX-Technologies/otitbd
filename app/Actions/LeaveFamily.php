<?php

namespace App\Actions;

use App\Enums\MemberStatus;
use App\Enums\TransferStatus;
use App\Models\Media;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\PersonPhoto;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Someone stops being family: they leave, or the owner removes them. Access ends first, then
 * what they added is deleted if they asked for that. A removed person's row stays as declined,
 * so they cannot ask again at once.
 */
class LeaveFamily
{
    public function handle(MemorialMember $member, bool $takeAway, ?User $removedBy = null): void
    {
        $memorial = $member->memorial;

        $gone = DB::transaction(function () use ($member, $memorial, $removedBy): bool {
            // The page first, as when an offer is accepted: whoever became its owner meanwhile stays.
            Memorial::query()->lockForUpdate()->findOrFail($memorial->id);
            $member = $memorial->members()->active()->with('user')->find($member->id);
            if ($member === null) {
                return false;
            }

            // Also an offer made to their number: they must not take the page over afterwards.
            $phone = $member->user->phone;
            $memorial->transfers()->where('status', TransferStatus::Pending)
                ->where(fn (Builder $query) => $query->where('to_user_id', $member->user_id)
                    ->when($phone !== null, fn (Builder $query) => $query->orWhere('to_phone', $phone)))
                ->update(['status' => TransferStatus::Cancelled, 'to_phone' => null, 'decided_at' => now()]);

            $removedBy === null ? $member->delete() : $member->update([
                'status' => MemberStatus::Declined,
                'decided_by' => $removedBy->id,
                'decided_at' => now(),
            ]);

            return true;
        });

        if ($gone && $takeAway) {
            // One by one, so each file goes with its row.
            $memorial->media()->where('uploaded_by', $member->user_id)->get()->each(fn (Media $media) => $media->delete());
            PersonPhoto::query()->where('uploaded_by', $member->user_id)->whereRelation('person', 'home_memorial_id', $memorial->id)
                ->get()->each(fn (PersonPhoto $photo) => $photo->delete());
            $memorial->stories()->where('user_id', $member->user_id)->delete();
        }
    }
}
