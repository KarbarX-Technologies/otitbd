<?php

namespace App\Enums;

/** Where a death report stands: waiting for an admin, or decided. */
enum DeathReportStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';
}
