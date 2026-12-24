<?php

namespace App\Enums;

/** What the form offers: who the new person is to the one already in the tree. */
enum Relation: string
{
    case Father = 'father';
    case Mother = 'mother';
    case Spouse = 'spouse';
    case Son = 'son';
    case Daughter = 'daughter';
    case Brother = 'brother';
    case Sister = 'sister';

    public function isParent(): bool
    {
        return $this === self::Father || $this === self::Mother;
    }

    public function isChild(): bool
    {
        return $this === self::Son || $this === self::Daughter;
    }

    /** What the word itself says; a spouse's is the other one, when the person's own is known. */
    public function gender(?Gender $of): ?Gender
    {
        return match ($this) {
            self::Father, self::Son, self::Brother => Gender::Male,
            self::Mother, self::Daughter, self::Sister => Gender::Female,
            self::Spouse => match ($of) {
                Gender::Male => Gender::Female, Gender::Female => Gender::Male, null => null
            },
        };
    }

    /** The word on the button: স্ত্রী for a man, স্বামী for a woman. */
    public function label(?Gender $of): string
    {
        return __('tree.relations.'.($this === self::Spouse ? match ($of) {
            Gender::Male => 'wife', Gender::Female => 'husband', null => 'spouse'
        } : $this->value));
    }
}
