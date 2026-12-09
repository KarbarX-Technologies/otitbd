<?php

namespace App\Enums;

/** How exactly a birth or death date is known. Year and About keep the date at 1 January. */
enum DatePrecision: string
{
    case Day = 'day';
    case Year = 'year';
    case About = 'about';
}
