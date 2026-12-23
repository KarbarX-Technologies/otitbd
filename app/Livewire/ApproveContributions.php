<?php

namespace App\Livewire;

use App\Enums\Audience;
use App\Enums\MediaStatus;
use App\Models\Media;
use App\Models\Memorial;
use App\Models\MemorialStory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * What relatives added, for the owner to decide: everyone, only the family, or gone. Nothing
 * a member adds reaches the public any other way.
 */
class ApproveContributions extends Component
{
    #[Locked]
    public int $memorialId;

    public function mount(Memorial $memorial): void
    {
        Gate::authorize('approve', $memorial);

        $this->memorialId = $memorial->id;
    }

    /** $seen is the fingerprint of what the screen showed; only showing everyone needs it. */
    public function decide(string $type, int $id, string $audience, string $seen = ''): void
    {
        if ($audience === Audience::Everyone->value) {
            $this->showEveryone($type, $id, $seen);
        } elseif ($audience === Audience::Family->value) {
            $this->item($type, $id)?->update(['audience' => Audience::Family]);
        }
    }

    public function remove(string $type, int $id): void
    {
        $this->item($type, $id)?->delete();
    }

    /**
     * Show everyone all that was on the screen. The screen sends what it showed, so what arrived
     * or changed since is never approved unseen.
     *
     * @param  array<int, string>  $media  Fingerprint by id.
     * @param  array<int, string>  $stories  Fingerprint by id.
     */
    public function approveAll(array $media, array $stories): void
    {
        foreach (['media' => $media, 'story' => $stories] as $type => $shown) {
            foreach ($shown as $id => $seen) {
                $this->showEveryone($type, (int) $id, (string) $seen, onlyWaiting: true);
            }
        }
    }

    public function render(): View
    {
        $memorial = $this->memorial();
        $stories = $memorial->stories()->get();

        return view('livewire.approve-contributions', [
            'memorial' => $memorial,
            'names' => $memorial->familyNames(),
            'media' => $memorial->media()->with('uploader')->where('audience', Audience::Waiting)->where('status', MediaStatus::Ready)->get(),
            'stories' => $stories->where('audience', Audience::Waiting),
            'decided' => $stories->where('audience', '!=', Audience::Waiting),
        ]);
    }

    /** Its writer may have changed it since the owner looked: then it is shown again, not approved. */
    private function showEveryone(string $type, int $id, string $seen, bool $onlyWaiting = false): void
    {
        DB::transaction(function () use ($type, $id, $seen, $onlyWaiting): void {
            $item = $this->item($type, $id, lock: true);
            if ($item === null || ($onlyWaiting && $item->audience !== Audience::Waiting)) {
                return;
            }
            if (! hash_equals($item->fingerprint(), $seen)) {
                $this->addError($type.'-'.$id, __('family.approve_changed'));

                return;
            }

            $item->update(['audience' => Audience::Everyone]);
        });
    }

    private function item(string $type, int $id, bool $lock = false): Media|MemorialStory|null
    {
        $memorial = $this->memorial();

        return match ($type) {
            'media' => $memorial->media()->whereKey($id)->when($lock, fn ($query) => $query->lockForUpdate())->first(),
            'story' => $memorial->stories()->whereKey($id)->when($lock, fn ($query) => $query->lockForUpdate())->first(),
            default => null,
        };
    }

    /** The page, checked again on every call. */
    private function memorial(): Memorial
    {
        $memorial = Memorial::query()->findOrFail($this->memorialId);
        Gate::authorize('approve', $memorial);

        return $memorial;
    }
}
