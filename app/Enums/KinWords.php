<?php

namespace App\Enums;

/** Which relation words a family uses, chosen by example. No religion is named or stored. */
enum KinWords: string
{
    /** দাদা, নানা, চাচা, ফুফু, খালা */
    case Dada = 'dada';
    /** ঠাকুরদা, দাদু, কাকা, পিসি, মাসি */
    case Thakurda = 'thakurda';
}
