<?php

namespace App\Http\Controllers;

use App\Enums\TransferCause;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Models\Memorial;
use App\Models\MemorialTransfer;
use App\Support\FamilyInbox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** A member asks an admin for a page whose owner has died or cannot be reached; the owner may answer. */
class PageRequestController extends Controller
{
    public function create(Memorial $memorial): View
    {
        abort_if(Gate::denies('requestPage', $memorial), 404);

        return view('family.ask', ['memorial' => $memorial, 'waiting' => $this->pending($memorial)]);
    }

    public function store(Request $request, Memorial $memorial): RedirectResponse
    {
        abort_if(Gate::denies('requestPage', $memorial), 404);

        /** @var array{cause: string, reason: string} $fields */
        $fields = $request->validate([
            'cause' => ['required', Rule::enum(TransferCause::class)],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'cause' => __('family.ask_cause_required'),
            'reason.required' => __('family.ask_reason_required'),
        ]);

        $sent = DB::transaction(function () use ($request, $memorial, $fields): bool {
            $memorial = Memorial::query()->lockForUpdate()->findOrFail($memorial->id);
            if ($this->pending($memorial)) {
                return false;
            }
            $memorial->transfers()->create([
                'from_user_id' => $memorial->owner_id,
                'to_user_id' => $request->user()?->id,
                'kind' => TransferKind::Request,
                'status' => TransferStatus::Pending,
                'cause' => $fields['cause'],
                'reason' => trim($fields['reason']),
            ]);

            return true;
        });

        if ($sent) {
            FamilyInbox::tellOwner($memorial, always: true);
        }

        return redirect()->route('memorials.members', $memorial)->with('status', __($sent ? 'family.ask_sent' : 'family.ask_waiting'));
    }

    /** The owner agrees or objects, and may change their mind; an admin still decides. */
    public function answer(Request $request, MemorialTransfer $transfer): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || $transfer->kind !== TransferKind::Request || $transfer->status !== TransferStatus::Pending
            || $transfer->memorial->owner_id !== $user->id, 404);

        $request->validate(['answer' => ['required', Rule::in([MemorialTransfer::AGREES, MemorialTransfer::OBJECTS])]]);
        // Only while it still waits: an admin may have decided meanwhile.
        MemorialTransfer::query()->live()->whereKey($transfer->id)->update(['owner_answer' => $request->input('answer')]);

        return redirect()->route('my.memorials')->with('status', __('family.ask_answered'));
    }

    private function pending(Memorial $memorial): bool
    {
        return $memorial->transfers()->live()->where('kind', TransferKind::Request)->exists();
    }
}
