<?php

namespace App\Livewire\Admin;

use App\Support\NotableSection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/** An admin turns the বরেণ্য section (and with it every বরেণ্য page) on or off. */
class NotableSectionForm extends Component
{
    public bool $enabled = false;

    public function mount(): void
    {
        Gate::authorize('admin');

        $this->enabled = NotableSection::enabled();
    }

    public function save(): void
    {
        Gate::authorize('admin');

        NotableSection::setEnabled($this->enabled);

        session()->flash('status', __('admin.settings.saved'));
        $this->redirectRoute('admin.settings');
    }

    public function render(): View
    {
        return view('livewire.admin.notable-section-form');
    }
}
