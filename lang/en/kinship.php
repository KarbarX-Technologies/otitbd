<?php

/* English has one set of words; "dada" and "thakurda" stay empty. The keys are as in lang/bn/kinship.php. */
$cousins = [];
foreach (['father.brother', 'father.sister', 'mother.brother', 'mother.sister'] as $line) {
    foreach (['son', 'daughter', 'child'] as $child) {
        $cousins["$line.$child"] = 'cousin';
    }
}
$grandchildren = [];
foreach (['son', 'daughter', 'child'] as $line) {
    $grandchildren += ["$line.son" => 'grandson', "$line.daughter" => 'granddaughter', "$line.child" => 'grandchild'];
}

return [
    'relative' => 'relative',
    'of' => ':of :word',
    'you' => 'You',
    'middle' => 'The person of this page',
    'words' => [
        'father' => 'father', 'mother' => 'mother', 'parent' => 'parent',
        'brother' => 'brother', 'sister' => 'sister', 'sibling' => 'brother or sister',
        'son' => 'son', 'daughter' => 'daughter', 'child' => 'child',
        'husband' => 'husband', 'wife' => 'wife', 'spouse' => 'spouse',
        'father.father' => 'grandfather', 'father.mother' => 'grandmother', 'mother.father' => 'grandfather', 'mother.mother' => 'grandmother',
        'father.father.father' => 'great-grandfather', 'father.father.mother' => 'great-grandmother',
        'mother.father.father' => 'great-grandfather', 'mother.father.mother' => 'great-grandmother',
        'father.brother' => 'uncle', 'father.brother.wife' => 'aunt', 'father.sister' => 'aunt', 'father.sister.husband' => 'uncle',
        'mother.brother' => 'uncle', 'mother.brother.wife' => 'aunt', 'mother.sister' => 'aunt', 'mother.sister.husband' => 'uncle',
        'brother.son' => 'nephew', 'sister.son' => 'nephew', 'brother.daughter' => 'niece', 'sister.daughter' => 'niece',
        'brother.wife' => 'sister-in-law', 'sister.husband' => 'brother-in-law',
        'husband.father' => 'father-in-law', 'wife.father' => 'father-in-law', 'spouse.father' => 'father-in-law',
        'husband.mother' => 'mother-in-law', 'wife.mother' => 'mother-in-law', 'spouse.mother' => 'mother-in-law',
        'son.wife' => 'daughter-in-law', 'daughter.husband' => 'son-in-law',
        ...$cousins,
        ...$grandchildren,
    ],
    'dada' => [],
    'thakurda' => [],
];
