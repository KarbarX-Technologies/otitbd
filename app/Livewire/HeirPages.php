<?php

namespace App\Livewire;

use App\Enums\DatePrecision;
use App\Enums\DeathReportStatus;
use App\Models\DeathReport;
use App\Models\Memorial;
use App\Support\TypedDate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

/**
 * For an heir: the people who named their phone, and a short form to tell us one has died.
 * The owner sees their own page here too (signing in with the person's own phone). Every
 * action checks again; nothing on the page changes until an admin approves.
 */
class HeirPages extends Component
{
    /** The page whose form is open; checked again on submit. */
    public ?int $reportingId = null;

    public string $deathPrecision = 'day';

    public string $deathValue = '';

    public string $note = '';

    public function open(int $id): void
    {
        $memorial = Memorial::query()->findOrFail($id);
        Gate::authorize('reportDeath', $memorial);

        $this->reset('deathPrecision', 'deathValue', 'note');
        $this->resetValidation();
        $this->reportingId = $memorial->id;
    }

    public function cancel(): void
    {
        $this->reportingId = null;
    }

    public function submit(): void
    {
        $memorial = Memorial::query()->findOrFail($this->reportingId);
        Gate::authorize('reportDeath', $memorial);

        $this->validate([
            'deathPrecision' => ['required', Rule::enum(DatePrecision::class)],
            'note' => ['nullable', 'string', 'max:2000'],
        ], [
            'deathPrecision.required' => __('admin.memorial.date_missing'),
            'note.max' => __('heirs.report.note_long'),
        ]);

        $death = TypedDate::parse($this->deathPrecision, $this->deathValue, 'deathValue');
        if ($memorial->birth_date !== null && $death !== null && $death < $memorial->birth_date->format('Y-m-d')) {
            throw ValidationException::withMessages(['deathValue' => __('admin.memorial.death_before_birth')]);
        }

        if ($memorial->deathReports()->where('status', DeathReportStatus::Pending)->exists()) {
            throw ValidationException::withMessages(['deathValue' => __('heirs.report.already_waiting')]);
        }

        try {
            $memorial->deathReports()->create([
                'reporter_id' => Auth::id(),
                'death_date' => $death,
                'death_precision' => $this->deathPrecision,
                'note' => filled($this->note) ? trim($this->note) : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['deathValue' => __('heirs.report.already_waiting')]);
        }

        $this->reportingId = null;
        session()->flash('status', __('heirs.report.sent'));
    }

    public function render(): View
    {
        $user = Auth::user();
        abort_if($user === null, 403);

        $pages = Memorial::query()->reportableBy($user)
            ->withExists(['deathReports as has_pending_report' => fn ($query) => $query->where('status', DeathReportStatus::Pending)])
            ->orderBy('name_bn')
            ->get(['id', 'name_bn', 'name_en', 'owner_id']);

        // The reporter's own decided reports, so they learn the outcome.
        $decided = DeathReport::query()->where('reporter_id', $user->id)
            ->where('status', '!=', DeathReportStatus::Pending)
            ->with('memorial:id,slug,name_bn,name_en,owner_id')
            ->latest('decided_at')->limit(20)->get();

        return view('livewire.heir-pages', ['pages' => $pages, 'decided' => $decided, 'userId' => $user->id]);
    }
}
