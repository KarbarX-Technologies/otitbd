<?php

namespace App\Livewire\Admin;

use App\Support\PaymentDetails;
use App\Support\Phone;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

/** An admin sets where gifts are sent: the bKash number and kind, and the bank details. */
class PaymentDetailsForm extends Component
{
    public string $bkashNumber = '';

    public string $bkashType = 'personal';

    public string $bankDetails = '';

    public function mount(): void
    {
        Gate::authorize('admin');

        $number = PaymentDetails::bkashNumber();
        $this->bkashNumber = $number !== null ? Phone::local($number) : '';
        $this->bkashType = PaymentDetails::bkashType();
        $this->bankDetails = PaymentDetails::bankDetails() ?? '';
    }

    public function save(): void
    {
        Gate::authorize('admin');

        $this->validate([
            'bkashNumber' => ['nullable', 'string', 'max:30'],
            'bkashType' => ['required', Rule::in(PaymentDetails::BKASH_TYPES)],
            'bankDetails' => ['nullable', 'string', 'max:1000'],
        ], [
            'bkashNumber.*' => __('admin.payment.bkash_invalid'),
            'bkashType.*' => __('admin.payment.bkash_invalid'),
            'bankDetails.*' => __('admin.memorial.too_long'),
        ]);

        $number = null;
        if (filled(trim($this->bkashNumber))) {
            $number = Phone::toE164($this->bkashNumber);
            if ($number === null) {
                throw ValidationException::withMessages(['bkashNumber' => __('admin.payment.bkash_invalid')]);
            }
        }

        PaymentDetails::save($number, $this->bkashType, filled(trim($this->bankDetails)) ? trim($this->bankDetails) : null);

        session()->flash('status', __('admin.settings.saved'));
        $this->redirectRoute('admin.settings');
    }

    public function render(): View
    {
        return view('livewire.admin.payment-details-form', ['types' => PaymentDetails::BKASH_TYPES]);
    }
}
