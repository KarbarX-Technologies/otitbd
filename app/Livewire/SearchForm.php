<?php

namespace App\Livewire;

use App\Models\District;
use App\Models\Union;
use App\Models\Upazila;
use App\Support\Areas\NearestArea;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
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

    /** "home": filters in a row under the search box; "results": filters in a column beside the results. */
    #[Locked]
    public string $layout = 'home';

    public function updatedDistrict(): void
    {
        $this->upazila = null;
        $this->union = null;
    }

    public function updatedUpazila(): void
    {
        $this->union = null;
    }

    /**
     * The "my area" button: fill district, upazila and union from the phone's position.
     * The position is used for this one lookup and never stored or logged.
     */
    public function useLocation(mixed $lat, mixed $lng, NearestArea $nearest): bool
    {
        if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return false;
        }

        $area = $nearest->find((float) $lat, (float) $lng);

        if ($area === null) {
            return false;
        }

        [$this->district, $this->upazila, $this->union] = [$area['district'], $area['upazila'], $area['union']];
        $this->dispatch('area-located', district: $area['district']);

        return true;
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
