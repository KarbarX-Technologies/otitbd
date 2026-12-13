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
 * the person is alive: those stay with admins.
 */
class MemorialEditor extends Component
{
    use MemorialFields;

    #[Locked]
    public ?int $memorialId = null;

    /** Set by an admin; read here only so the form hides the death date and keeps consent. */
    #[Locked]
    public bool $isLiving = false;

    public function mount(?Memorial $memorial = null): void
    {
        if ($memorial === null || ! $memorial->exists) {
            Gate::authorize('create', Memorial::class);

            return;
        }

        Gate::authorize('update', $memorial);

        $this->memorialId = $memorial->id;
        $this->isLiving = $memorial->is_living;
        $this->fillFields($memorial);
    }

    public function save(): void
    {
        $memorial = $this->memorialId !== null ? Memorial::query()->findOrFail($this->memorialId) : new Memorial;
        Gate::authorize(...$memorial->exists ? ['update', $memorial] : ['create', Memorial::class]);

        $fields = $this->validatedFields((bool) $memorial->is_living);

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
