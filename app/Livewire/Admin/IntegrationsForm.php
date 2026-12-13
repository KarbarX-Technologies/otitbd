<?php

namespace App\Livewire\Admin;

use App\Support\Numerals;
use App\Support\Phone;
use App\Support\Settings;
use App\Support\SmsSender;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

/**
 * An admin chooses the SMS gateway and saves its credentials (encrypted; never shown back,
 * left empty they stay as saved), the cost of one SMS for the public ledger, and a daily
 * cap that stops a flood of sign-in codes from running up the bill.
 */
class IntegrationsForm extends Component
{
    public string $provider = 'log';

    public string $credentials = '';

    public string $costPaisa = '0';

    public string $dailyCap = '0';

    public string $testPhone = '';

    public function mount(): void
    {
        Gate::authorize('admin');

        $this->provider = SmsSender::provider();
        $this->costPaisa = (string) SmsSender::costPaisa();
        $this->dailyCap = (string) max(0, Settings::int('sms.daily_cap'));
    }

    public function save(): void
    {
        Gate::authorize('admin');

        $this->costPaisa = Numerals::toWestern(trim($this->costPaisa));
        $this->dailyCap = Numerals::toWestern(trim($this->dailyCap));
        $this->validate([
            'provider' => ['required', Rule::in(SmsSender::PROVIDERS)],
            'credentials' => ['nullable', 'string', 'max:2000'],
            'costPaisa' => ['required', 'integer', 'between:0,10000'],
            'dailyCap' => ['required', 'integer', 'between:0,100000'],
        ], [
            'provider.*' => __('admin.integrations.provider_invalid'),
            'credentials.*' => __('admin.integrations.credentials_invalid'),
            'costPaisa.*' => __('admin.integrations.cost_invalid'),
            'dailyCap.*' => __('admin.integrations.cap_invalid'),
        ]);

        $credentials = trim($this->credentials);
        if ($credentials !== '') {
            $decoded = json_decode($credentials, true);
            if (! is_array($decoded) || $decoded === [] || array_is_list($decoded)) {
                throw ValidationException::withMessages(['credentials' => __('admin.integrations.credentials_invalid')]);
            }
            Settings::setSecret('sms.credentials', (string) json_encode($decoded));
        }

        Settings::set('sms.provider', $this->provider);
        Settings::set('sms.cost_paisa', (int) $this->costPaisa);
        Settings::set('sms.daily_cap', (int) $this->dailyCap);

        session()->flash('status', __('admin.integrations.saved'));
        $this->redirectRoute('admin.integrations');
    }

    /** Sends one test SMS with the saved settings; the result shows in the SMS log. */
    public function sendTest(): void
    {
        Gate::authorize('admin');

        $phone = Phone::toE164(Numerals::toWestern(trim($this->testPhone)));
        if ($phone === null) {
            throw ValidationException::withMessages(['testPhone' => __('admin.integrations.test_phone_invalid')]);
        }

        if (! SmsSender::available()) {
            throw ValidationException::withMessages(['testPhone' => __('admin.integrations.test_unavailable')]);
        }

        SmsSender::send($phone, __('admin.integrations.test_message', [], 'bn'), 'test');

        session()->flash('status', __('admin.integrations.test_sent'));
        $this->redirectRoute('admin.integrations');
    }

    public function render(): View
    {
        return view('livewire.admin.integrations-form', [
            'providers' => SmsSender::PROVIDERS,
            'hasCredentials' => SmsSender::credentials() !== [],
        ]);
    }
}
