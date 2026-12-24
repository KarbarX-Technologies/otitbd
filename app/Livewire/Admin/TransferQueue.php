<?php

namespace App\Livewire\Admin;

use App\Actions\TransferMemorial;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Models\Memorial;
use App\Models\MemorialTransfer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Members asking for a page whose owner has died or cannot be reached. The admin sees the
 * reason, the owner's answer and how long it has waited, and nothing from inside the page.
 */
class TransferQueue extends Component
{
    public function mount(): void
    {
        Gate::authorize('admin');
    }

    /** Nothing happens when it was already decided or the person is no longer a member. */
    public function approve(int $id, TransferMemorial $transfer): void
    {
        Gate::authorize('admin');
        $pageId = $this->pending()->whereKey($id)->value('memorial_id');

        DB::transaction(function () use ($id, $pageId, $transfer): void {
            // The page first, as when a member leaves, then the request as it is now.
            $memorial = Memorial::query()->lockForUpdate()->find($pageId);
            $request = $this->pending()->lockForUpdate()->find($id);
            if ($memorial === null || $request?->to === null || ! $memorial->hasActiveMember($request->to)) {
                return;
            }

            $transfer->handle($memorial, $request->to, TransferKind::Request, Auth::user(), asked: $request);
        });
    }

    public function decline(int $id): void
    {
        Gate::authorize('admin');

        $this->pending()->whereKey($id)->update(['status' => TransferStatus::Declined, 'decided_by' => Auth::id(), 'decided_at' => now()]);
    }

    public function render(): View
    {
        $requests = $this->pending()->with(['memorial.members', 'to'])->oldest('id')->get();

        return view('livewire.admin.transfer-queue', ['requests' => $requests]);
    }

    /** Waiting requests, for the admin menu. */
    public static function waitingCount(): int
    {
        return MemorialTransfer::query()->live()->where('kind', TransferKind::Request)->count();
    }

    /** @return Builder<MemorialTransfer> */
    private function pending(): Builder
    {
        return MemorialTransfer::query()->live()->where('kind', TransferKind::Request);
    }
}
