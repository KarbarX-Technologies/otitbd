<?php

namespace App\Livewire;

use App\Actions\LeaveFamily;
use App\Enums\MemberStatus;
use App\Models\Memorial;
use App\Models\MemorialInvite;
use App\Models\MemorialMember;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A page's family: who is in it, who would like to join, and inviting others. The owner sees
 * everyone waiting; a member only those they invited. Every action checks again on the server.
 */
class FamilyManager extends Component
{
    /** Links one person may make in an hour. */
    public const INVITES_PER_HOUR = 20;

    #[Locked]
    public int $memorialId;

    /** The link just made. Its secret is not stored, so it is shown only now. */
    #[Locked]
    public ?string $inviteUrl = null;

    public function mount(Memorial $memorial): void
    {
        Gate::authorize('seeFamily', $memorial);

        $this->memorialId = $memorial->id;
    }

    public function invite(): void
    {
        $memorial = $this->memorial();
        Gate::authorize('invite', $memorial);
        /** @var User $user */
        $user = Auth::user();

        if (! RateLimiter::attempt('family-invite:'.$user->id, self::INVITES_PER_HOUR, fn () => true, 3600)) {
            $this->addError('invite', __('family.invite_too_many'));

            return;
        }

        $this->inviteUrl = route('family.join', MemorialInvite::issue($memorial, $user));
    }

    public function closeInvite(): void
    {
        $this->inviteUrl = null;
    }

    public function confirm(int $id): void
    {
        $this->decide($id, MemberStatus::Active);
    }

    public function decline(int $id): void
    {
        $this->decide($id, MemberStatus::Declined);
    }

    /** The owner removes a member; their photos and story stay. */
    public function remove(int $id, LeaveFamily $leave): void
    {
        $memorial = $this->memorial();
        Gate::authorize('manageMembers', $memorial);

        $member = $memorial->members()->active()->whereKey($id)->first();
        if ($member !== null) {
            $leave->handle($member, takeAway: false, removedBy: Auth::user());
        }
    }

    public function leave(bool $takeAway, LeaveFamily $leave): void
    {
        $member = $this->memorial()->members()->active()->where('user_id', Auth::id())->first();
        if ($member === null) {
            return;
        }

        $leave->handle($member, $takeAway);
        session()->flash('status', __('family.left'));
        $this->redirectRoute('my.memorials');
    }

    public function render(): View
    {
        $memorial = $this->memorial();
        /** @var User $user */
        $user = Auth::user();
        $isOwner = $memorial->owner_id === $user->id;
        $active = $memorial->members()->active()->get();

        return view('livewire.family-manager', [
            'memorial' => $memorial,
            'user' => $user,
            'isOwner' => $isOwner,
            'owner' => $memorial->owner,
            'active' => $active,
            'pending' => ! $memorial->takesTreeMembers() ? collect() : $memorial->members()->pending()->with(['user', 'inviter'])
                ->when(! $isOwner, fn ($query) => $query->where('invited_by', $user->id))->get()
                ->filter(fn (MemorialMember $member) => $isOwner || ! $member->waitsForOwner()),
            'treeOnly' => $memorial->isOwnPageWhileAlive(),
            'names' => $active->mapWithKeys(fn (MemorialMember $member) => [$member->user_id => $member->label()]),
        ]);
    }

    private function decide(int $id, MemberStatus $status): void
    {
        $memorial = $this->memorial();
        $member = $memorial->members()->pending()->whereKey($id)->first();
        if ($member === null) {
            return;
        }
        Gate::authorize('confirmMember', [$memorial, $member]);

        $memorial->members()->pending()->whereKey($id)
            ->update(['status' => $status, 'decided_by' => Auth::id(), 'decided_at' => now()]);

        if ($status === MemberStatus::Active) {
            // Invited as someone in the tree: from now on that entry is theirs.
            MemorialInvite::query()->where('memorial_id', $memorial->id)->where('used_by', $member->user_id)->whereNotNull('person_id')
                ->latest('used_at')->first()?->person?->claimFor($member->user);
        }
    }

    /** The page, checked again on every call. */
    private function memorial(): Memorial
    {
        $memorial = Memorial::query()->findOrFail($this->memorialId);
        Gate::authorize('seeFamily', $memorial);

        return $memorial;
    }
}
