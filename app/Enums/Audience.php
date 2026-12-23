<?php

namespace App\Enums;

/** Who sees a photo, video or story: the family while it waits, the family by choice, or whoever may open the page. */
enum Audience: string
{
    case Waiting = 'waiting';
    case Family = 'family';
    case Everyone = 'everyone';
}
