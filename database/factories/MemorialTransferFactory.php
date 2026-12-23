<?php

namespace Database\Factories;

use App\Enums\TransferCause;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Models\Memorial;
use App\Models\MemorialTransfer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An owner's offer waiting for an answer; request() is a member asking an admin.
 *
 * @extends Factory<MemorialTransfer>
 */
class MemorialTransferFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'memorial_id' => Memorial::factory()->familyOnly(),
            'kind' => TransferKind::Owner,
            'status' => TransferStatus::Pending,
        ];
    }

    public function request(): static
    {
        return $this->state(['kind' => TransferKind::Request, 'cause' => TransferCause::Died, 'reason' => 'তিনি গত মাসে মারা গেছেন।']);
    }
}
