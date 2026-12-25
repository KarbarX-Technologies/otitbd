<?php

namespace App\Enums;

/** Where a question sent to a phone number stands. The asker sees the first two and Declined as one and the same. */
enum RelativeRequestStatus: string
{
    /** Stored; nobody has been asked, and maybe nobody will be. */
    case Sent = 'sent';

    /** Someone has been asked and has not answered. */
    case Waiting = 'waiting';

    case Agreed = 'agreed';

    /** The one who was asked said no, or took a yes back. */
    case Declined = 'declined';

    /** The asker took it back. */
    case Ended = 'ended';
}
