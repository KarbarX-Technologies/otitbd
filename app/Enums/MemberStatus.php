<?php

namespace App\Enums;

/** Where someone stands with a page's family. Declined also covers a member the owner removed. */
enum MemberStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Declined = 'declined';
}
