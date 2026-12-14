<?php

namespace App\Livewire\Admin;

use App\Support\Numerals;
use App\Support\Settings;
use App\Support\StorageCost;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * What R2 storage costs per GB a month, and how many GBs are free; shown with what is stored
 * now. Once a month the stored GBs are added to the public ledger at this rate.
 */
class StorageCostForm extends Component
{
    public string $ratePaisa = '0';

    public string $freeGb = '10';

    public function mount(): void
    {
        Gate::authorize('admin');

        $this->ratePaisa = (string) StorageCost::ratePaisa();
        $this->freeGb = (string) StorageCost::freeGb();
    }

    public function save(): void
    {
        Gate::authorize('admin');

        $this->ratePaisa = Numerals::toWestern(trim($this->ratePaisa));
        $this->freeGb = Numerals::toWestern(trim($this->freeGb));
        $this->validate([
            'ratePaisa' => ['required', 'integer', 'between:0,100000'],
            'freeGb' => ['required', 'integer', 'between:0,10000'],
        ], [
            'ratePaisa.*' => __('admin.storage.rate_invalid'),
            'freeGb.*' => __('admin.storage.free_invalid'),
        ]);

        Settings::set('storage.rate_paisa_per_gb', (int) $this->ratePaisa);
        Settings::set('storage.free_gb', (int) $this->freeGb);

        session()->flash('status', __('admin.integrations.saved'));
        $this->redirectRoute('admin.integrations');
    }

    public function render(): View
    {
        $media = StorageCost::mediaBytes();
        $backups = StorageCost::backupBytes();

        return view('livewire.admin.storage-cost-form', [
            'mediaGb' => StorageCost::gb($media),
            'backupGb' => $backups === null ? null : StorageCost::gb($backups),
            'monthPaisa' => StorageCost::paisaFor($media + (int) $backups),
        ]);
    }
}
