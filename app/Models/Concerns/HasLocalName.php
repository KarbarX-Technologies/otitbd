<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Areas carry name_bn and name_en; `name` is the one for the current language.
 */
trait HasLocalName
{
    /** @return Attribute<string, never> */
    protected function name(): Attribute
    {
        return Attribute::get(fn (): string => app()->getLocale() === 'en' ? $this->name_en : $this->name_bn);
    }

    /**
     * Sort by the name in the current language.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOrderByName(Builder $query): void
    {
        $query->orderBy(app()->getLocale() === 'en' ? 'name_en' : 'name_bn');
    }
}
