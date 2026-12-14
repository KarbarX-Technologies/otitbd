<?php

namespace App\Livewire;

use App\Models\Memorial;
use App\Models\MemorialHeir;
use App\Support\Phone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * On a person's own page, while alive: the heirs they name by phone, who may report the death
 * later. Only the owner sees or changes them; every action checks again on the server.
 */
class HeirManager extends Component
{
    #[Locked]
    public int $memorialId;

    public string $phone = '';

    public string $note = '';

    public function mount(Memorial $memorial): void
    {
        Gate::authorize('manageHeirs', $memorial);

        $this->memorialId = $memorial->id;
    }

    public function add(): void
    {
        $this->validate([
            'phone' => ['required', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:80'],
        ], [
            'phone.required' => __('heirs.phone_required'),
            'phone.max' => __('heirs.phone_invalid'),
            'note.max' => __('heirs.note_long'),
        ]);

        $phone = Phone::toE164($this->phone);
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('heirs.phone_invalid')]);
        }
        if ($phone === Auth::user()?->phone) {
            throw ValidationException::withMessages(['phone' => __('heirs.phone_own')]);
        }

        DB::transaction(function () use ($phone): void {
            // Lock the page so two quick adds cannot pass the limit together.
            $memorial = $this->memorial(lock: true);

            if ($memorial->heirs()->where('phone', $phone)->exists()) {
                throw ValidationException::withMessages(['phone' => __('heirs.phone_taken')]);
            }
            if ($memorial->heirs()->count() >= MemorialHeir::MAX_PER_PAGE) {
                throw ValidationException::withMessages(['phone' => __('heirs.too_many', ['max' => MemorialHeir::MAX_PER_PAGE])]);
            }

            $memorial->heirs()->create([
                'phone' => $phone,
                'note' => filled($this->note) ? trim($this->note) : null,
            ]);
        });

        $this->reset('phone', 'note');
    }

    public function remove(int $id): void
    {
        $this->memorial()->heirs()->whereKey($id)->delete();
    }

    public function render(): View
    {
        return view('livewire.heir-manager', [
            'heirs' => $this->memorial()->heirs()->get(),
            'max' => MemorialHeir::MAX_PER_PAGE,
        ]);
    }

    /** The page, checked again on every call. */
    private function memorial(bool $lock = false): Memorial
    {
        $memorial = Memorial::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($this->memorialId);
        Gate::authorize('manageHeirs', $memorial);

        return $memorial;
    }
}
