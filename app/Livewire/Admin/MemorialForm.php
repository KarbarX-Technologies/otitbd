<?php

namespace App\Livewire\Admin;

use App\Enums\Visibility;
use App\Livewire\Concerns\MemorialFields;
use App\Models\Memorial;
use App\Models\User;
use App\Support\Numerals;
use App\Support\Phone;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * An admin enters or edits a memorial page by hand, for a family that asked for help.
 * A new page starts family-only; a living person's page can never be public without
 * their consent (checked here and again by Memorial::scopePubliclyListed).
 */
class MemorialForm extends Component
{
    use MemorialFields;

    #[Locked]
    public ?int $memorialId = null;

    public bool $isLiving = false;

    public bool $livingConsent = false;

    public string $fundedUntil = '';

    public string $ownerPhone = '';

    public function mount(?Memorial $memorial = null): void
    {
        Gate::authorize('admin');

        if ($memorial === null || ! $memorial->exists) {
            return;
        }

        $this->memorialId = $memorial->id;
        $this->fillFields($memorial);
        $this->isLiving = $memorial->is_living;
        $this->livingConsent = $memorial->living_consent_at !== null;
        $this->fundedUntil = (string) $memorial->funded_until;
        $this->ownerPhone = $memorial->owner_id !== null ? Phone::local((string) User::query()->whereKey($memorial->owner_id)->value('phone')) : '';
    }

    public function save(): void
    {
        Gate::authorize('admin');

        $this->fundedUntil = Numerals::toWestern(trim($this->fundedUntil));
        $fields = $this->validatedFields($this->isLiving, [
            'fundedUntil' => ['nullable', 'integer', 'between:2000,2200'],
            'ownerPhone' => ['nullable', 'string', 'max:30'],
        ], [
            'fundedUntil.*' => __('admin.memorial.year_invalid'),
        ]);

        if ($this->isLiving && $this->visibility === Visibility::Public->value && ! $this->livingConsent) {
            throw ValidationException::withMessages(['livingConsent' => __('admin.memorial.consent_needed')]);
        }

        $memorial = $this->memorialId !== null ? Memorial::query()->findOrFail($this->memorialId) : new Memorial;

        $memorial->fill([
            ...$fields,
            'is_living' => $this->isLiving,
            'living_consent_at' => $this->isLiving && $this->livingConsent ? ($memorial->living_consent_at ?? now()) : null,
            'funded_until' => $this->fundedUntil !== '' ? (int) $this->fundedUntil : null,
            'owner_id' => $this->ownerId(),
        ])->save();

        session()->flash('status', __('admin.memorial.saved', ['name' => $memorial->name_bn]));
        $this->redirectRoute('admin.memorials.index');
    }

    public function render(): View
    {
        return view('livewire.admin.memorial-form', $this->areaOptions());
    }

    /** The owner by phone; a number that has never signed in gets an account to sign in to later. */
    private function ownerId(): ?int
    {
        if (blank($this->ownerPhone)) {
            return null;
        }

        $phone = Phone::toE164($this->ownerPhone);
        if ($phone === null) {
            throw ValidationException::withMessages(['ownerPhone' => __('auth.phone_invalid')]);
        }

        return User::query()->firstOrCreate(['phone' => $phone])->id;
    }
}
