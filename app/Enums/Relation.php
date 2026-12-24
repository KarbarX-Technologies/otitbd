<?php

namespace App\Enums;

/** What the form offers: who the new person is to the one already in the tree. */
enum Relation: string
{
    case Father = 'father';
    case Mother = 'mother';
    /** Only in a link to the form, when it is not known which of the next two it is. */
    case Spouse = 'spouse';
    case Wife = 'wife';
    case Husband = 'husband';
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

    public function isSibling(): bool
    {
        return $this === self::Brother || $this === self::Sister;
    }

    public function isPartner(): bool
    {
        return in_array($this, [self::Spouse, self::Wife, self::Husband], true);
    }

    /**
     * What may be asked about someone's husband or wife: one word when it is known which, else both.
     *
     * @return list<self>
     */
    public static function partnersFor(?Gender $of): array
    {
        return match ($of) {
            Gender::Male => [self::Wife], Gender::Female => [self::Husband], null => [self::Wife, self::Husband]
        };
    }

    /** What the word itself says; a spouse's is the other one, when the person's own is known. */
    public function gender(?Gender $of): ?Gender
    {
        return match ($this) {
            self::Father, self::Son, self::Brother, self::Husband => Gender::Male,
            self::Mother, self::Daughter, self::Sister, self::Wife => Gender::Female,
            self::Spouse => $of?->other(),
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
