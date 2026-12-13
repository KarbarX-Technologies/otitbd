<?php

namespace App\Livewire\Admin;

use App\Support\MediaLimits;
use App\Support\Numerals;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/** An admin sets how large and how many photos and videos a page may have. */
class MediaLimitsForm extends Component
{
    /** @var array<string, string> */
    public array $limits = [];

    public function mount(): void
    {
        Gate::authorize('admin');

        $this->limits = array_map(fn (int $value): string => (string) $value, MediaLimits::all());
    }

    public function save(): void
    {
        Gate::authorize('admin');

        $this->limits = array_map(fn (mixed $value): string => Numerals::toWestern(trim((string) $value)), $this->limits);

        $rules = [];
        $messages = [];
        foreach (MediaLimits::FIELDS as $field => $rule) {
            $rules['limits.'.$field] = ['required', 'integer', 'between:'.$rule['min'].','.$rule['max']];
            $messages['limits.'.$field.'.*'] = __('admin.settings.out_of_range', ['min' => $rule['min'], 'max' => $rule['max']]);
        }
        $this->validate($rules, $messages);

        MediaLimits::save(array_map(fn (string $value): int => (int) $value, $this->limits));

        session()->flash('status', __('admin.settings.saved'));
        $this->redirectRoute('admin.settings');
    }

    public function render(): View
    {
        return view('livewire.admin.media-limits-form', ['fields' => MediaLimits::FIELDS]);
    }
}
