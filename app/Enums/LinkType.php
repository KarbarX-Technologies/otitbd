<?php

namespace App\Enums;

/** The only two relations stored. Siblings, uncles and grandparents are worked out. */
enum LinkType: string
{
    /** From the parent to the child. */
    case ParentOf = 'parent_of';
    /** The smaller id first. */
    case SpouseOf = 'spouse_of';
}
