<?php

namespace App\Enums;

/** Who may see a memorial page. Only Public pages are listed, searched or put in sitemaps. */
enum Visibility: string
{
    case Public = 'public';
    case Family = 'family';
    case Link = 'link';
}
