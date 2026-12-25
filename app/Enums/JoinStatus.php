<?php

namespace App\Enums;

/** Where the joining of two families' trees stands. */
enum JoinStatus: string
{
    /** A link was made; nobody has answered it. */
    case Sent = 'sent';

    /** The other family chose their entry; the one who sent the link has not said yes. */
    case Chosen = 'chosen';

    case Joined = 'joined';

    case Declined = 'declined';

    /** Joined once, and taken apart by one of the two owners. */
    case Parted = 'parted';
}
