<?php

namespace App\Livewire;

use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\MemorialTransfer;
use App\Support\Phone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The owner gives the page to a member or to a mobile number: choose, look once more, then
 * wait for a yes. A number is treated the same whether or not it has an account, so this
 * screen never shows who has one.
 */
class HandOver extends Component
{
    #[Locked]
    public int $memorialId;

    /** A member's account id, or "phone". */
    public string $choice = '';

    public string $phone = '';

    public bool $confirming = false;

    /** Who was chosen, for the last look. */
    #[Locked]
    public string $chosen = '';

    public function mount(Memorial $memorial): void
    {
        Gate::authorize('transfer', $memorial);

        $this->memorialId = $memorial->id;
    }

    public function next(): void
    {
        $this->chosen = $this->target($this->memorial())['label'];
        $this->confirming = true;
    }

    public function back(): void
    {
        $this->confirming = false;
    }

    public function send(): void
    {
        // If the person can no longer be chosen, the error shows beside the choices.
        $this->confirming = false;

        DB::transaction(function (): void {
            $memorial = $this->memorial(lock: true);
            if ($this->offer($memorial) !== null) {
                return;
            }
            $target = $this->target($memorial);

            // An expired offer is still "pending" in the table and would hold the one place.
            $memorial->transfers()->where('kind', TransferKind::Owner)->where('status', TransferStatus::Pending)
                ->update(['status' => TransferStatus::Cancelled, 'to_phone' => null, 'decided_at' => now()]);

            $memorial->transfers()->create([
                'from_user_id' => Auth::id(),
                'to_user_id' => $target['user_id'],
                'to_phone' => $target['phone'],
                'kind' => TransferKind::Owner,
                'status' => TransferStatus::Pending,
            ]);
        });

        $this->reset('choice', 'phone', 'chosen');
    }

    public function cancel(): void
    {
        $this->memorial()->transfers()->where('kind', TransferKind::Owner)->where('status', TransferStatus::Pending)
            ->update(['status' => TransferStatus::Cancelled, 'to_phone' => null, 'decided_by' => Auth::id(), 'decided_at' => now()]);
    }

    public function render(): View
    {
        $memorial = $this->memorial();
        $offer = $this->offer($memorial);
        $members = $memorial->members()->active()->get();

        return view('livewire.hand-over', [
            'memorial' => $memorial,
            'members' => $members,
            'offer' => $offer,
            'targetName' => match (true) {
                $offer === null => $this->chosen,
                $offer->to_phone !== null => Phone::local($offer->to_phone),
                default => $members->firstWhere('user_id', $offer->to_user_id)?->label() ?? __('family.someone'),
            },
        ]);
    }

    /**
     * @return array{user_id: int|null, phone: string|null, label: string}
     *
     * @throws ValidationException when nobody, or nobody possible, is chosen
     */
    private function target(Memorial $memorial): array
    {
        if ($this->choice === 'phone') {
            $phone = Phone::toE164($this->phone);
            if ($phone === null) {
                throw ValidationException::withMessages(['phone' => __('heirs.phone_invalid')]);
            }
            if ($phone === Auth::user()?->phone) {
                throw ValidationException::withMessages(['phone' => __('family.hand_phone_own')]);
            }

            return ['user_id' => null, 'phone' => $phone, 'label' => Phone::local($phone)];
        }

        $member = ctype_digit($this->choice)
            ? $memorial->members()->active()->where('user_id', (int) $this->choice)->first() : null;
        if (! $member instanceof MemorialMember) {
            throw ValidationException::withMessages(['choice' => __('family.hand_choose')]);
        }

        return ['user_id' => $member->user_id, 'phone' => null, 'label' => $member->label()];
    }

    private function offer(Memorial $memorial): ?MemorialTransfer
    {
        return $memorial->transfers()->live()->where('kind', TransferKind::Owner)->first();
    }

    /** The page, checked again on every call. */
    private function memorial(bool $lock = false): Memorial
    {
        $memorial = Memorial::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($this->memorialId);
        Gate::authorize('transfer', $memorial);

        return $memorial;
    }
}
