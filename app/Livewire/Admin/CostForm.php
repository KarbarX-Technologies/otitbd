<?php

namespace App\Livewire\Admin;

use App\Enums\CostCategory;
use App\Models\Cost;
use App\Support\Money;
use App\Support\Numerals;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * An admin records or corrects one bill for the public cost ledger. The amount is typed in
 * taka and kept as whole paisa.
 */
class CostForm extends Component
{
    #[Locked]
    public ?int $costId = null;

    public string $category = '';

    public string $amount = '';

    public string $spentOn = '';

    public string $note = '';

    public function mount(?Cost $cost = null): void
    {
        Gate::authorize('admin');

        if ($cost === null || ! $cost->exists) {
            $this->spentOn = now(config('app.display_timezone'))->toDateString();

            return;
        }

        $this->costId = $cost->id;
        $this->category = $cost->category->value;
        $this->amount = str_replace(',', '', Money::taka($cost->amount_paisa));
        $this->spentOn = $cost->spent_on->toDateString();
        $this->note = (string) $cost->note;
    }

    public function save(): void
    {
        Gate::authorize('admin');

        $this->spentOn = Numerals::toWestern(trim($this->spentOn));
        $this->validate([
            'category' => ['required', Rule::enum(CostCategory::class)],
            'amount' => ['required', 'string'],
            'spentOn' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(config('app.display_timezone'))->toDateString()],
            'note' => ['nullable', 'string', 'max:200'],
        ], [
            'category.*' => __('admin.cost.category_required'),
            'amount.*' => __('admin.cost.amount_invalid'),
            'spentOn.*' => __('admin.cost.date_invalid'),
            'note.*' => __('admin.cost.note_too_long'),
        ]);

        $paisa = Money::toPaisa($this->amount);
        if ($paisa === null || $paisa < 1) {
            throw ValidationException::withMessages(['amount' => __('admin.cost.amount_invalid')]);
        }

        $cost = $this->costId !== null ? Cost::query()->findOrFail($this->costId) : new Cost;
        $cost->fill([
            'category' => $this->category,
            'amount_paisa' => $paisa,
            'spent_on' => $this->spentOn,
            'note' => trim($this->note) !== '' ? trim($this->note) : null,
        ])->save();

        session()->flash('status', __('admin.cost.saved'));
        $this->redirectRoute('admin.costs.index');
    }

    public function render(): View
    {
        return view('livewire.admin.cost-form', ['categories' => CostCategory::cases()]);
    }
}
