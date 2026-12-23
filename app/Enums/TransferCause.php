<?php

namespace App\Enums;

/** What a member says when asking an admin for a page. */
enum TransferCause: string
{
    case Died = 'died';
    case Unreachable = 'unreachable';
    case Other = 'other';
}
