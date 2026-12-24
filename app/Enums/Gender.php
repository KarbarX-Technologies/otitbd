<?php

namespace App\Enums;

/** Only for the right relation word; null on a person means "not known". */
enum Gender: string
{
    case Male = 'male';
    case Female = 'female';

    /** Of the husband or wife. */
    public function other(): self
    {
        return $this === self::Male ? self::Female : self::Male;
    }
}
