<?php

namespace Database\Factories;

use App\Enums\ContributionMethod;
use App\Enums\ContributionStatus;
use App\Models\Contribution;
use App\Support\ClaimFiles;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A waiting bKash gift for the general fund.
 *
 * @extends Factory<Contribution>
 */
class ContributionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'memorial_id' => null,
            'method' => ContributionMethod::Bkash,
            'sender_phone' => '+88017'.fake()->numerify('########'),
            'amount_paisa' => 50000,
            'transaction_id' => Str::upper(Str::random(10)),
            'status' => ContributionStatus::Pending,
        ];
    }

    public function approved(): static
    {
        return $this->state(['status' => ContributionStatus::Approved, 'decided_at' => now()]);
    }

    public function declined(): static
    {
        return $this->state(['status' => ContributionStatus::Declined, 'decided_at' => now()]);
    }

    /** With a receipt already in the server's private store. */
    public function withReceipt(): static
    {
        return $this->state(fn (): array => [
            'receipt_disk' => ClaimFiles::LOCAL,
            'receipt_path' => Contribution::RECEIPT_FOLDER.'/'.Str::random(40),
            'receipt_mime' => 'image/jpeg',
            'receipt_uploaded_at' => now(),
        ])->afterCreating(fn (Contribution $gift) => ClaimFiles::disk(ClaimFiles::LOCAL)->put((string) $gift->receipt_path, 'receipt'));
    }
}
