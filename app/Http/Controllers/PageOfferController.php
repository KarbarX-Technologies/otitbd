<?php

namespace App\Http\Controllers;

use App\Actions\AcceptPageOffer;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Models\MemorialTransfer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The person offered a page answers. Anyone else is told there is nothing here. */
class PageOfferController extends Controller
{
    public function accept(Request $request, MemorialTransfer $transfer, AcceptPageOffer $accept): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $transfer->isFor($user), 404);

        $done = $accept->handle($transfer, $user);

        return redirect()->route('my.memorials')->with('status', $done
            ? __('family.offer_accepted', ['name' => $transfer->memorial->name]) : __('family.offer_gone'));
    }

    public function decline(Request $request, MemorialTransfer $transfer): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $transfer->isFor($user), 404);

        $declined = MemorialTransfer::query()->live()->whereKey($transfer->id)->where('kind', TransferKind::Owner)
            ->update(['status' => TransferStatus::Declined, 'to_phone' => null, 'decided_by' => $user->id, 'decided_at' => now()]);

        return redirect()->route('my.memorials')->with('status', __($declined > 0 ? 'family.offer_declined' : 'family.offer_gone'));
    }
}
