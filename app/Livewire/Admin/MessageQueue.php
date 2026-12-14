<?php

namespace App\Livewire\Admin;

use App\Models\MemorialMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Visitors' messages on pages nobody looks after (বরেণ্য), which admins approve. Messages on a
 * page a family owns are theirs to decide and never listed here. Every action checks again.
 */
class MessageQueue extends Component
{
    /** How many shown messages to list, newest first. */
    private const APPROVED_LIMIT = 50;

    public function mount(): void
    {
        Gate::authorize('admin');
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
        return view('livewire.admin.message-queue', [
            'pending' => self::query()->pending()->with('memorial')->latest('id')->get(),
            'approved' => self::query()->approved()->with('memorial')->latest('id')->limit(self::APPROVED_LIMIT)->get(),
        ]);
    }

    /**
     * Messages on pages with no owner.
     *
     * @return Builder<MemorialMessage>
     */
    public static function query(): Builder
    {
        return MemorialMessage::query()->whereHas('memorial', fn (Builder $page) => $page->whereNull('owner_id'));
    }

    /** One listed message, after checking again that this admin may decide on its page. */
    private function message(int $id): ?MemorialMessage
    {
        $message = self::query()->with('memorial')->whereKey($id)->first();
        if ($message !== null) {
            Gate::authorize('moderate', $message->memorial);
        }

        return $message;
    }
}
