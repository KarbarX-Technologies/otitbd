<?php

namespace App\Livewire;

use App\Models\Memorial;
use App\Models\MemorialMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Visitors' messages on one page, for whoever approves them: the owner, or an admin on a page
 * with no owner. Waiting messages can be approved or deleted; shown ones can be deleted.
 * Every action checks again on the server.
 */
class MessageModeration extends Component
{
    #[Locked]
    public int $memorialId;

    public function mount(Memorial $memorial): void
    {
        Gate::authorize('moderate', $memorial);

        $this->memorialId = $memorial->id;
    }

    public function approve(int $id): void
    {
        $message = $this->message($id);
        if ($message !== null && $message->approved_at === null) {
            $message->update(['approved_at' => now()]);
        }
    }

    public function remove(int $id): void
    {
        $this->message($id)?->delete();
    }

    public function render(): View
    {
        $messages = $this->memorial()->messages()->get();

        return view('livewire.message-moderation', [
            'pending' => $messages->whereNull('approved_at'),
            'approved' => $messages->whereNotNull('approved_at'),
        ]);
    }

    /** The page, checked again on every call. */
    private function memorial(): Memorial
    {
        $memorial = Memorial::query()->findOrFail($this->memorialId);
        Gate::authorize('moderate', $memorial);

        return $memorial;
    }

    private function message(int $id): ?MemorialMessage
    {
        return $this->memorial()->messages()->whereKey($id)->first();
    }
}
