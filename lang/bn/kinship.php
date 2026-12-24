<?php

/*
| Relation words. "words" are the same for every family; "dada" and "thakurda" are the two sets
| a family chooses between by example. A key is the path from one person to the other.
*/
return [
    'relative' => 'আত্মীয়',
    'of' => ':of :word',
    'you' => 'আপনি',
    'middle' => 'এই পাতার মানুষ',
    'words' => [
        'father' => 'বাবা', 'mother' => 'মা', 'parent' => 'বাবা বা মা',
        'brother' => 'ভাই', 'sister' => 'বোন', 'sibling' => 'ভাই বা বোন',
        'son' => 'ছেলে', 'daughter' => 'মেয়ে', 'child' => 'সন্তান',
        'husband' => 'স্বামী', 'wife' => 'স্ত্রী', 'spouse' => 'স্বামী বা স্ত্রী',

        'son.son' => 'নাতি', 'daughter.son' => 'নাতি', 'child.son' => 'নাতি',
        'son.daughter' => 'নাতনি', 'daughter.daughter' => 'নাতনি', 'child.daughter' => 'নাতনি',
        'son.child' => 'নাতি বা নাতনি', 'daughter.child' => 'নাতি বা নাতনি', 'child.child' => 'নাতি বা নাতনি',

        'mother.brother' => 'মামা', 'mother.brother.wife' => 'মামি',
        'mother.brother.son' => 'মামাতো ভাই', 'mother.brother.daughter' => 'মামাতো বোন', 'mother.brother.child' => 'মামাতো ভাই বা বোন',

        'husband.father' => 'শ্বশুর', 'wife.father' => 'শ্বশুর', 'spouse.father' => 'শ্বশুর',
        'husband.mother' => 'শাশুড়ি', 'wife.mother' => 'শাশুড়ি', 'spouse.mother' => 'শাশুড়ি',
        'son.wife' => 'পুত্রবধূ', 'daughter.husband' => 'জামাই',
    ],
    'dada' => [
        'father.father' => 'দাদা', 'father.mother' => 'দাদি', 'mother.father' => 'নানা', 'mother.mother' => 'নানি',
        'father.father.father' => 'পরদাদা', 'father.father.mother' => 'পরদাদি',
        'mother.father.father' => 'পরনানা', 'mother.father.mother' => 'পরনানি',
        'father.brother' => 'চাচা', 'father.brother.wife' => 'চাচি',
        'father.sister' => 'ফুফু', 'father.sister.husband' => 'ফুফা',
        'mother.sister' => 'খালা', 'mother.sister.husband' => 'খালু',
        'father.brother.son' => 'চাচাতো ভাই', 'father.brother.daughter' => 'চাচাতো বোন', 'father.brother.child' => 'চাচাতো ভাই বা বোন',
        'father.sister.son' => 'ফুফাতো ভাই', 'father.sister.daughter' => 'ফুফাতো বোন', 'father.sister.child' => 'ফুফাতো ভাই বা বোন',
        'mother.sister.son' => 'খালাতো ভাই', 'mother.sister.daughter' => 'খালাতো বোন', 'mother.sister.child' => 'খালাতো ভাই বা বোন',
        'brother.son' => 'ভাতিজা', 'brother.daughter' => 'ভাতিজি',
        'sister.son' => 'ভাগ্নে', 'sister.daughter' => 'ভাগ্নি',
        'brother.wife' => 'ভাবি', 'sister.husband' => 'দুলাভাই',
    ],
    'thakurda' => [
        'father.father' => 'ঠাকুরদা', 'father.mother' => 'ঠাকুমা', 'mother.father' => 'দাদু', 'mother.mother' => 'দিদিমা',
        'father.brother' => 'কাকা', 'father.brother.wife' => 'কাকিমা',
        'father.sister' => 'পিসি', 'father.sister.husband' => 'পিসেমশাই',
        'mother.sister' => 'মাসি', 'mother.sister.husband' => 'মেসোমশাই',
        'father.brother.son' => 'কাকাতো ভাই', 'father.brother.daughter' => 'কাকাতো বোন', 'father.brother.child' => 'কাকাতো ভাই বা বোন',
        'father.sister.son' => 'পিসতুতো ভাই', 'father.sister.daughter' => 'পিসতুতো বোন', 'father.sister.child' => 'পিসতুতো ভাই বা বোন',
        'mother.sister.son' => 'মাসতুতো ভাই', 'mother.sister.daughter' => 'মাসতুতো বোন', 'mother.sister.child' => 'মাসতুতো ভাই বা বোন',
        'brother.son' => 'ভাইপো', 'brother.daughter' => 'ভাইঝি',
        'sister.son' => 'বোনপো', 'sister.daughter' => 'বোনঝি',
        'brother.wife' => 'বউদি', 'sister.husband' => 'জামাইবাবু',
    ],
];
