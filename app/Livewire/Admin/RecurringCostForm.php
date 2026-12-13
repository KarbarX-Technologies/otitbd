<?php

namespace App\Livewire\Admin;

use App\Enums\CostCategory;
use App\Enums\CostRepeat;
use App\Models\RecurringCost;
use App\Support\Money;
use App\Support\Numerals;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * An admin sets up a bill that comes back every month or year, or changes it (a new amount
 * after a server upgrade applies from the next due date; past entries stay as they were).
 */
class RecurringCostForm extends Component
{
    #[Locked]
    public ?int $recurringCostId = null;

    public string $category = '';

    public string $amount = '';

    public string $every = 'month';

    public string $nextDueOn = '';

    public string $note = '';

    public function mount(?RecurringCost $recurringCost = null): void
    {
        Gate::authorize('admin');

        if ($recurringCost === null || ! $recurringCost->exists) {
            return;
        }

        $this->recurringCostId = $recurringCost->id;
        $this->category = $recurringCost->category->value;
        $this->amount = str_replace(',', '', Money::taka($recurringCost->amount_paisa));
        $this->every = $recurringCost->every->value;
        $this->nextDueOn = $recurringCost->next_due_on->toDateString();
        $this->note = (string) $recurringCost->note;
    }

    public function save(): void
    {
        Gate::authorize('admin');

        $this->nextDueOn = Numerals::toWestern(trim($this->nextDueOn));
        $this->validate([
            'category' => ['required', Rule::enum(CostCategory::class)],
            'amount' => ['required', 'string'],
            'every' => ['required', Rule::enum(CostRepeat::class)],
            'nextDueOn' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:200'],
        ], [
            'category.*' => __('admin.cost.category_required'),
            'amount.*' => __('admin.cost.amount_invalid'),
            'every.*' => __('admin.recurring.every_invalid'),
            'nextDueOn.*' => __('admin.recurring.date_invalid'),
            'note.*' => __('admin.cost.note_too_long'),
        ]);

        if (Carbon::parse($this->nextDueOn)->day > 28) {
            throw ValidationException::withMessages(['nextDueOn' => __('admin.recurring.date_invalid')]);
        }

        $paisa = Money::toPaisa($this->amount);
        if ($paisa === null || $paisa < 1) {
            throw ValidationException::withMessages(['amount' => __('admin.cost.amount_invalid')]);
        }

        $bill = $this->recurringCostId !== null ? RecurringCost::query()->findOrFail($this->recurringCostId) : new RecurringCost;
        $bill->fill([
            'category' => $this->category,
            'amount_paisa' => $paisa,
            'every' => $this->every,
            'next_due_on' => $this->nextDueOn,
            'note' => trim($this->note) !== '' ? trim($this->note) : null,
        ])->save();

        session()->flash('status', __('admin.recurring.saved'));
        $this->redirectRoute('admin.costs.index');
    }

    public function render(): View
    {
        return view('livewire.admin.recurring-cost-form', [
            'categories' => CostCategory::cases(),
            'repeats' => CostRepeat::cases(),
        ]);
    }
}
