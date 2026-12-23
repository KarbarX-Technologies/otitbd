<?php

namespace App\Enums;

/** Why a page changes hands: the owner gave it, a member asked an admin, an admin did it, or a death report. */
enum TransferKind: string
{
    case Owner = 'owner';
    case Request = 'request';
    case Admin = 'admin';
    case Death = 'death';
}
