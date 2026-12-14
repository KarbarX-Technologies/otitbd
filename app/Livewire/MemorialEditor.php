<?php

namespace App\Livewire;

use App\Enums\Visibility;
use App\Livewire\Concerns\MemorialFields;
use App\Models\Memorial;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A family member makes a memorial page for someone who has died, or edits a page they own.
 * The maker becomes the owner. The form never sets the owner, the funding year or whether
 * the person is alive: those stay with admins. The one exception is a person's own page,
 * made while alive: it is about them, living, and stays family-only.
 */
class MemorialEditor extends Component
{
    use MemorialFields;

    #[Locked]
    public ?int $memorialId = null;

    /** Set by an admin; read here only so the form hides the death date and keeps consent. */
    #[Locked]
    public bool $isLiving = false;

    /** The signed-in person's own page, made while alive: living, and only they can see it. */
    #[Locked]
    public bool $isOwnPage = false;

    public function mount(?Memorial $memorial = null, bool $own = false): void
    {
        if ($memorial === null || ! $memorial->exists) {
            Gate::authorize('create', Memorial::class);
            $this->isOwnPage = $this->isLiving = $own;

            return;
        }

        Gate::authorize('update', $memorial);

        $this->memorialId = $memorial->id;
        $this->isLiving = $memorial->is_living;
        $this->isOwnPage = $memorial->isOwnPageWhileAlive();
        $this->fillFields($memorial);
    }

    public function save(): void
    {
        $memorial = $this->memorialId !== null ? Memorial::query()->findOrFail($this->memorialId) : new Memorial;
        Gate::authorize(...$memorial->exists ? ['update', $memorial] : ['create', Memorial::class]);

        if (! $memorial->exists && $this->isOwnPage) {
            $existing = Auth::user()?->ownPage()->first();
            if ($existing !== null) {
                $this->redirectRoute('memorials.edit', $existing);

                return;
            }
            $memorial->is_living = true;
            $memorial->subject_user_id = Auth::id();
        }

        $fields = $this->validatedFields((bool) $memorial->is_living);

        if ($memorial->isOwnPageWhileAlive() && $this->visibility !== Visibility::Family->value) {
            throw ValidationException::withMessages(['visibility' => __('editor.own_page_private')]);
        }

        if ($memorial->is_living && $this->visibility === Visibility::Public->value && $memorial->living_consent_at === null) {
            throw ValidationException::withMessages(['visibility' => __('editor.consent_needed')]);
        }

        $memorial->fill($fields);
        $memorial->owner_id ??= Auth::id();
        $memorial->save();

        session()->flash('status', __('editor.saved'));
        $this->redirectRoute('memorials.show', $memorial);
    }

    public function render(): View
    {
        return view('livewire.memorial-editor', $this->areaOptions());
    }
}
