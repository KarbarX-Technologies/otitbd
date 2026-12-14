<?php

namespace App\Enums;

/** The field a বরেণ্য person is remembered for. No politicians (decided 2026-12-14). */
enum NotableField: string
{
    case Poet = 'poet';
    case Writer = 'writer';
    case Scientist = 'scientist';
    case Researcher = 'researcher';
    case Doctor = 'doctor';
    case Engineer = 'engineer';
    case Artist = 'artist';
    case Musician = 'musician';
    case Educator = 'educator';
    case SocialReformer = 'reformer';
}
