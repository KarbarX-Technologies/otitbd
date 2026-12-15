<?php

namespace App\Enums;

/** Where a reported gift stands: waiting for an admin to check it, or decided. */
enum ContributionStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';
}
