<?php

return [
    'errors' => [
        'self' => 'Nobody can be their own relative.',
        'mismatch' => 'These relations do not fit together. Please check again.',
        'two_parents' => 'Both parents are already in the tree.',
        'parent_younger' => 'A parent cannot be born after their child.',
        'other_page' => 'People on two pages can be joined only when one person looks after both.',
        'has_father' => 'Their father is already in the tree.',
        'has_mother' => 'Their mother is already in the tree.',
        'other_word' => 'This relation does not fit the person of that page. Choose another relation or page.',
        'parent_first' => 'To add a brother or sister, add a parent first.',
        'full' => 'One page can hold up to 500 people.',
        'name' => 'Write the name.',
        'living' => 'Choose living or passed away.',
        'year' => 'Write a four-digit year, such as 1965.',
        'relation' => 'Choose who they are.',
    ],
    'relations' => [
        'father' => 'Father', 'mother' => 'Mother', 'wife' => 'Wife', 'husband' => 'Husband', 'spouse' => 'Husband or wife',
        'son' => 'Son', 'daughter' => 'Daughter', 'brother' => 'Brother', 'sister' => 'Sister',
    ],
];
