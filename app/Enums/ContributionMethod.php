<?php

namespace App\Enums;

/** How a gift was sent: there is no payment gateway, only these two. */
enum ContributionMethod: string
{
    case Bkash = 'bkash';
    case Bank = 'bank';
}
