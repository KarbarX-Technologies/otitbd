<?php

namespace App\Livewire;

use App\Models\District;
use App\Models\Union;
use App\Models\Upazila;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\View;
use Livewire\Component;

/**
 * The name search with its area filters: district > upazila > union, then a typed village.
 * It submits as a plain GET form, so it still works before Livewire has loaded.
 */
class SearchForm extends Component
{
    public string $query = '';

    public ?int $district = null;

    public ?int $upazila = null;

    public ?int $union = null;

    public string $village = '';

    public function updatedDistrict(): void
    {
        $this->upazila = null;
        $this->union = null;
    }

    public function updatedUpazila(): void
    {
        $this->union = null;
    }

    public function render(): View
    {
        $districts = District::query()->orderByName()->get(['id', 'name_bn', 'name_en', 'aliases']);
        $upazilas = $this->district === null ? new Collection
            : Upazila::query()->where('district_id', $this->district)->orderByName()->get(['id', 'name_bn', 'name_en', 'aliases']);
        $unions = $this->upazila === null ? new Collection
            : Union::query()->where('upazila_id', $this->upazila)->orderByName()->get(['id', 'name_bn', 'name_en']);

        /* Drop any choice that does not belong under its parent (tampered or stale input). */
        $this->district = $districts->contains('id', $this->district) ? $this->district : null;
        $this->upazila = $upazilas->contains('id', $this->upazila) ? $this->upazila : null;
        $this->union = $unions->contains('id', $this->union) ? $this->union : null;

        return view('livewire.search-form', compact('districts', 'upazilas', 'unions'));
    }
}
