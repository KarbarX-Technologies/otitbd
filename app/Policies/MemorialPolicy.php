<?php

namespace App\Policies;

use App\Enums\Visibility;
use App\Models\Memorial;
use App\Models\User;

/**
 * Who may open a memorial page.
 *
 * - public: anyone, unless it is a living person who has not consented.
 * - link: anyone holding the secret key from the family's link.
 * - family: family members only. There are no logins yet, so nobody for now.
 */
class MemorialPolicy
{
    public function view(?User $user, Memorial $memorial, ?string $key = null): bool
    {
        return match ($memorial->visibility) {
            Visibility::Public => $memorial->isPubliclyListed(),
            Visibility::Link => is_string($key) && $key !== '' && hash_equals($memorial->link_token, $key),
            Visibility::Family => false,
        };
    }
}
