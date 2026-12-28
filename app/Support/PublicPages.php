<?php

namespace App\Support;

use App\Models\Memorial;

final class PublicPages
{
    /** Indexable routes and the copy describing each page. */
    public const DESCRIPTIONS = [
        'home' => 'seo.home_description',
        'guide.memorials' => 'guides.memorials.intro',
        'guide.tree' => 'guides.tree.intro',
        'guide.guests' => 'guides.guests.intro',
        'districts.index' => 'seo.districts_description',
        'about' => 'about.lead',
        'privacy' => 'privacy.summary',
        'ledger' => 'ledger.intro',
        'contribute' => 'contribute.intro',
        'notable.index' => 'notable.intro',
    ];

    /** @return array{bn: string, en: string} */
    public static function languages(string $url): array
    {
        return ['bn' => $url, 'en' => $url.'?lang=en'];
    }

    public static function indexable(?string $route, ?Memorial $memorial): bool
    {
        if (request()->has('key')) {
            return false;
        }

        return match ($route) {
            'memorials.show' => $memorial?->isPubliclyListed() ?? false,
            'contribute' => ! request()->has('m'),
            'ledger' => ! request()->hasAny(['page', 'gifts']),
            default => isset(self::DESCRIPTIONS[$route]),
        };
    }
}
