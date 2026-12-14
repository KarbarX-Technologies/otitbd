<?php

namespace Database\Factories;

use App\Enums\DatePrecision;
use App\Enums\NotableField;
use App\Enums\Visibility;
use App\Models\Memorial;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A public page of someone who has died. States give the other visibilities and a living person.
 *
 * @extends Factory<Memorial>
 */
class MemorialFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name_bn' => 'রহিমা খাতুন',
            'name_en' => 'Rahima Khatun',
            'birth_date' => '1948-01-01',
            'birth_precision' => DatePrecision::Year,
            'death_date' => '2019-03-14',
            'death_precision' => DatePrecision::Day,
            'visibility' => Visibility::Public,
            'is_living' => false,
        ];
    }

    public function familyOnly(): static
    {
        return $this->state(['visibility' => Visibility::Family]);
    }

    public function linkOnly(): static
    {
        return $this->state(['visibility' => Visibility::Link]);
    }

    public function living(bool $consented = false): static
    {
        return $this->state([
            'is_living' => true,
            'death_date' => null,
            'death_precision' => null,
            'living_consent_at' => $consented ? now() : null,
        ]);
    }

    /** A বরেণ্য page: a field, a source and no owner. */
    public function notable(NotableField $field = NotableField::Poet): static
    {
        return $this->state([
            'owner_id' => null,
            'notable_field' => $field,
            'sources' => [['title' => 'বাংলাপিডিয়া', 'url' => 'https://bn.banglapedia.org/']],
        ]);
    }

    /** Died in this year, known only roughly. */
    public function diedAbout(int $year): static
    {
        return $this->state(['death_date' => "$year-01-01", 'death_precision' => DatePrecision::About]);
    }
}
