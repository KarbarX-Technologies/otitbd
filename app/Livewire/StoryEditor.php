<?php

namespace App\Livewire;

use App\Enums\Audience;
use App\Models\Memorial;
use App\Models\MemorialStory;
use App\Models\User;
use App\Support\FamilyInbox;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One person's own memory on a page: the owner's is for everyone at once, a member's waits
 * for the owner, and again after each change.
 */
class StoryEditor extends Component
{
    #[Locked]
    public int $memorialId;

    public string $body = '';

    public bool $showName = false;

    public ?string $saved = null;

    public function mount(Memorial $memorial): void
    {
        Gate::authorize('tellStory', $memorial);

        $this->memorialId = $memorial->id;
        $story = $this->story($memorial);
        $this->body = (string) $story?->body;
        $this->showName = (bool) $story?->show_name;
    }

    public function save(): void
    {
        $memorial = $this->memorial();
        $this->saved = null;
        $this->body = trim($this->body);
        $this->validate(['body' => ['required', 'string', 'max:'.MemorialStory::MAX_LENGTH]], [
            'body.required' => __('family.story_required'),
            'body.max' => __('family.story_long'),
        ]);

        /** @var User $user */
        $user = Auth::user();
        $isOwner = $memorial->owner_id === $user->id;
        $member = $isOwner ? null : $memorial->members()->active()->where('user_id', $user->id)->first();

        $isNew = false;

        // Locked: an approval at this moment must not stay on words the owner has not read.
        $story = DB::transaction(function () use ($memorial, $user, $isOwner, $member, &$isNew): MemorialStory {
            $story = $memorial->stories()->where('user_id', $user->id)->lockForUpdate()->first() ?? $memorial->stories()->make(['user_id' => $user->id]);
            $wasWaiting = $story->exists && $story->audience === Audience::Waiting;
            $story->fill([
                'body' => $this->body,
                'show_name' => $this->showName,
                'author_name' => $member->name ?? $user->name,
                'author_relation' => $isOwner ? $story->author_relation : $member?->relation,
            ]);
            if (! $story->exists || $story->isDirty(['body', 'show_name'])) {
                $story->audience = $isOwner ? Audience::Everyone : Audience::Waiting;
            }
            $story->save();
            $isNew = ! $wasWaiting && $story->audience === Audience::Waiting;

            return $story;
        });

        if ($isNew) {
            FamilyInbox::tellOwner($memorial);
        }
        $this->saved = __($story->audience === Audience::Waiting ? 'family.story_waits' : 'family.story_saved');
    }

    public function remove(): void
    {
        $this->story($this->memorial())?->delete();
        $this->reset('body', 'showName', 'saved');
    }

    public function render(): View
    {
        return view('livewire.story-editor', ['exists' => $this->story($this->memorial()) !== null]);
    }

    private function story(Memorial $memorial): ?MemorialStory
    {
        return $memorial->stories()->where('user_id', Auth::id())->first();
    }

    /** The page, checked again on every call. */
    private function memorial(): Memorial
    {
        $memorial = Memorial::query()->findOrFail($this->memorialId);
        Gate::authorize('tellStory', $memorial);

        return $memorial;
    }
}
