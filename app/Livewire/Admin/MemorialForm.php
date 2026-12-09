<?php

namespace App\Livewire\Admin;

use App\Enums\DatePrecision;
use App\Enums\Visibility;
use App\Models\District;
use App\Models\Memorial;
use App\Models\Union;
use App\Models\Upazila;
use App\Models\User;
use App\Support\Numerals;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * An admin enters or edits a memorial page by hand, for a family that asked for help.
 * A new page starts family-only; a living person's page can never be public without
 * their consent (checked here and again by Memorial::scopePubliclyListed).
 */
class MemorialForm extends Component
{
    #[Locked]
    public ?int $memorialId = null;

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

    public bool $isLiving = false;

    public bool $livingConsent = false;

    public string $fundedUntil = '';

    public string $ownerPhone = '';

    public function mount(?Memorial $memorial = null): void
    {
        Gate::authorize('admin');

        if ($memorial === null || ! $memorial->exists) {
            return;
        }

        $this->memorialId = $memorial->id;
        $this->nameBn = $memorial->name_bn;
        $this->nameEn = (string) $memorial->name_en;
        [$this->birthPrecision, $this->birthValue] = $this->dateFields($memorial->birth_precision, $memorial->birth_date);
        [$this->deathPrecision, $this->deathValue] = $this->dateFields($memorial->death_precision, $memorial->death_date);
        [$this->district, $this->upazila, $this->union] = [$memorial->district_id, $memorial->upazila_id, $memorial->union_id];
        $this->village = (string) $memorial->village;
        $this->story = (string) $memorial->story;
        $this->visibility = $memorial->visibility->value;
        $this->isLiving = $memorial->is_living;
        $this->livingConsent = $memorial->living_consent_at !== null;
        $this->fundedUntil = (string) $memorial->funded_until;
        $this->ownerPhone = $memorial->owner_id !== null ? Phone::local((string) User::query()->whereKey($memorial->owner_id)->value('phone')) : '';
    }

    public function updatedDistrict(): void
    {
        $this->upazila = null;
        $this->union = null;
    }

    public function updatedUpazila(): void
    {
        $this->union = null;
    }

    public function save(): void
    {
        Gate::authorize('admin');

        $this->fundedUntil = Numerals::toWestern(trim($this->fundedUntil));
        $this->validate([
            'nameBn' => ['required', 'string', 'max:120'],
            'nameEn' => ['nullable', 'string', 'max:120'],
            'birthPrecision' => ['nullable', Rule::enum(DatePrecision::class)],
            'deathPrecision' => ['nullable', Rule::enum(DatePrecision::class)],
            'village' => ['nullable', 'string', 'max:120'],
            'story' => ['nullable', 'string', 'max:20000'],
            'visibility' => ['required', Rule::enum(Visibility::class)],
            'fundedUntil' => ['nullable', 'integer', 'between:2000,2200'],
            'ownerPhone' => ['nullable', 'string', 'max:30'],
        ], [
            'nameBn.required' => __('admin.memorial.name_required'),
            'fundedUntil.*' => __('admin.memorial.year_invalid'),
            '*.max' => __('admin.memorial.too_long'),
        ]);

        $birth = $this->parseDate('birth');
        $death = $this->isLiving ? null : $this->parseDate('death');

        if ($birth !== null && $death !== null && $death < $birth) {
            throw ValidationException::withMessages(['deathValue' => __('admin.memorial.death_before_birth')]);
        }

        if ($this->isLiving && $this->visibility === Visibility::Public->value && ! $this->livingConsent) {
            throw ValidationException::withMessages(['livingConsent' => __('admin.memorial.consent_needed')]);
        }

        $memorial = $this->memorialId !== null ? Memorial::query()->findOrFail($this->memorialId) : new Memorial;
        [$districtId, $upazilaId, $unionId] = $this->checkedAreas();

        $memorial->fill([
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
            'is_living' => $this->isLiving,
            'living_consent_at' => $this->isLiving && $this->livingConsent ? ($memorial->living_consent_at ?? now()) : null,
            'funded_until' => $this->fundedUntil !== '' ? (int) $this->fundedUntil : null,
            'owner_id' => $this->ownerId(),
        ])->save();

        session()->flash('status', __('admin.memorial.saved', ['name' => $memorial->name_bn]));
        $this->redirectRoute('admin.memorials.index');
    }

    public function render(): View
    {
        $districts = District::query()->orderByName()->get(['id', 'name_bn', 'name_en', 'aliases']);
        $upazilas = $this->district === null ? new Collection
            : Upazila::query()->where('district_id', $this->district)->orderByName()->get(['id', 'name_bn', 'name_en', 'aliases']);
        $unions = $this->upazila === null ? new Collection
            : Union::query()->where('upazila_id', $this->upazila)->orderByName()->get(['id', 'name_bn', 'name_en']);

        return view('livewire.admin.memorial-form', compact('districts', 'upazilas', 'unions'));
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

    /** The owner by phone; a number that has never signed in gets an account to sign in to later. */
    private function ownerId(): ?int
    {
        if (blank($this->ownerPhone)) {
            return null;
        }

        $phone = Phone::toE164($this->ownerPhone);
        if ($phone === null) {
            throw ValidationException::withMessages(['ownerPhone' => __('auth.phone_invalid')]);
        }

        return User::query()->firstOrCreate(['phone' => $phone])->id;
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
