<?php

namespace App\Enums;

/** Only for the right relation word; null on a person means "not known". */
enum Gender: string
{
    case Male = 'male';
    case Female = 'female';
}
