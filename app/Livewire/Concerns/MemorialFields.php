<?php

namespace App\Livewire\Concerns;

use App\Enums\DatePrecision;
use App\Enums\Visibility;
use App\Models\District;
use App\Models\Memorial;
use App\Models\Union;
use App\Models\Upazila;
use App\Support\Numerals;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The fields of a memorial page that both the admin form and the family form edit:
 * names, dates, place, story, visibility and the "আজ স্মরণে" choice. Each form adds its own fields and its own
 * permission check; who may change what stays in the form that uses this.
 */
trait MemorialFields
{
    public string $nameBn = '';

    public string $nameEn = '';

    public string $birthPrecision = '';

    public string $birthValue = '';

    public string $deathPrecision = '';

    public string $deathValue = '';

    public ?int $district = null;

    public ?int $upazila = null;

    public ?int $union = null;

    public string $village = '';

    public string $story = '';

    public string $visibility = 'family';

    public bool $showOnAnniversary = false;

    public function updatedDistrict(): void
    {
        $this->upazila = null;
        $this->union = null;
    }

    public function updatedUpazila(): void
    {
        $this->union = null;
    }

    protected function fillFields(Memorial $memorial): void
    {
        $this->nameBn = $memorial->name_bn;
        $this->nameEn = (string) $memorial->name_en;
        [$this->birthPrecision, $this->birthValue] = $this->dateFields($memorial->birth_precision, $memorial->birth_date);
        [$this->deathPrecision, $this->deathValue] = $this->dateFields($memorial->death_precision, $memorial->death_date);
        [$this->district, $this->upazila, $this->union] = [$memorial->district_id, $memorial->upazila_id, $memorial->union_id];
        $this->village = (string) $memorial->village;
        $this->story = (string) $memorial->story;
        $this->visibility = $memorial->visibility->value;
        $this->showOnAnniversary = $memorial->show_on_anniversary;
    }

    /**
     * Check the shared fields (and any rules the form adds) and return them as page attributes.
     * A living person has no death date.
     *
     * @param  array<string, mixed>  $extraRules
     * @param  array<string, string>  $extraMessages
     * @return array<string, mixed>
     */
    protected function validatedFields(bool $isLiving, array $extraRules = [], array $extraMessages = []): array
    {
        $this->validate([
            'nameBn' => ['required', 'string', 'max:120'],
            'nameEn' => ['nullable', 'string', 'max:120'],
            'birthPrecision' => ['nullable', Rule::enum(DatePrecision::class)],
            'deathPrecision' => ['nullable', Rule::enum(DatePrecision::class)],
            'village' => ['nullable', 'string', 'max:120'],
            'story' => ['nullable', 'string', 'max:20000'],
            'visibility' => ['required', Rule::enum(Visibility::class)],
            'showOnAnniversary' => ['boolean'],
            ...$extraRules,
        ], [
            'nameBn.required' => __('admin.memorial.name_required'),
            '*.max' => __('admin.memorial.too_long'),
            ...$extraMessages,
        ]);

        $birth = $this->parseDate('birth');
        $death = $isLiving ? null : $this->parseDate('death');

        if ($birth !== null && $death !== null && $death < $birth) {
            throw ValidationException::withMessages(['deathValue' => __('admin.memorial.death_before_birth')]);
        }

        [$districtId, $upazilaId, $unionId] = $this->checkedAreas();

        return [
            'name_bn' => trim($this->nameBn),
            'name_en' => filled($this->nameEn) ? trim($this->nameEn) : null,
            'birth_date' => $birth,
            'birth_precision' => $birth !== null ? $this->birthPrecision : null,
            'death_date' => $death,
            'death_precision' => $death !== null ? $this->deathPrecision : null,
            'district_id' => $districtId,
            'upazila_id' => $upazilaId,
            'union_id' => $unionId,
            'village' => filled($this->village) ? trim($this->village) : null,
            'story' => filled($this->story) ? trim($this->story) : null,
            'visibility' => $this->visibility,
            'show_on_anniversary' => $this->showOnAnniversary,
        ];
    }

    /**
     * The area lists for the place pickers, each narrowed by the one above it.
     *
     * @return array{districts: Collection<int, District>, upazilas: Collection<int, Upazila>, unions: Collection<int, Union>}
     */
    protected function areaOptions(): array
    {
        return [
            'districts' => District::query()->orderByName()->get(['id', 'name_bn', 'name_en', 'aliases']),
            'upazilas' => $this->district === null ? new Collection
                : Upazila::query()->where('district_id', $this->district)->orderByName()->get(['id', 'name_bn', 'name_en', 'aliases']),
            'unions' => $this->upazila === null ? new Collection
                : Union::query()->where('upazila_id', $this->upazila)->orderByName()->get(['id', 'name_bn', 'name_en']),
        ];
    }

    /**
     * A date as typed: a full date for "day", a year for "year" and "about" (kept as 1 January).
     *
     * @param  'birth'|'death'  $which
     */
    private function parseDate(string $which): ?string
    {
        $precision = $this->{$which.'Precision'};
        $value = trim(Numerals::toWestern($this->{$which.'Value'}));
        $field = $which.'Value';

        if ($precision === '') {
            return null;
        }
        if ($value === '') {
            throw ValidationException::withMessages([$field => __('admin.memorial.date_missing')]);
        }

        if ($precision === DatePrecision::Day->value) {
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? Carbon::createFromFormat('!Y-m-d', $value) : null;
            if (! $date instanceof Carbon || $date->format('Y-m-d') !== $value || $date->year < 1800 || $date->isFuture()) {
                throw ValidationException::withMessages([$field => __('admin.memorial.date_invalid')]);
            }

            return $value;
        }

        if (preg_match('/^\d{4}$/', $value) !== 1 || (int) $value < 1800 || (int) $value > now()->year) {
            throw ValidationException::withMessages([$field => __('admin.memorial.year_invalid')]);
        }

        return $value.'-01-01';
    }

    /**
     * The chosen areas, each kept only if it lies inside the one above it.
     *
     * @return array{0: int|null, 1: int|null, 2: int|null}
     */
    private function checkedAreas(): array
    {
        $district = $this->district !== null && District::query()->whereKey($this->district)->exists() ? $this->district : null;
        $upazila = $district !== null && $this->upazila !== null
            && Upazila::query()->whereKey($this->upazila)->where('district_id', $district)->exists() ? $this->upazila : null;
        $union = $upazila !== null && $this->union !== null
            && Union::query()->whereKey($this->union)->where('upazila_id', $upazila)->exists() ? $this->union : null;

        return [$district, $upazila, $union];
    }

    /** @return array{0: string, 1: string} */
    private function dateFields(?DatePrecision $precision, ?Carbon $date): array
    {
        if ($precision === null || $date === null) {
            return ['', ''];
        }

        return [$precision->value, $precision === DatePrecision::Day ? $date->format('Y-m-d') : (string) $date->year];
    }
}
