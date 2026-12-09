<?php

namespace App\Support\Search;

use App\Enums\DatePrecision;
use App\Models\Memorial;
use Illuminate\Database\Eloquent\Builder;

/**
 * The home page search: a name (Bangla, English or Banglish, matched by its letters or its
 * sound), a vague memory read by LifePhrase, the area filters and a typed village.
 * Only publicly listed pages: public, and never a living person without consent.
 */
final class MemorialSearch
{
    /** A sound shorter than this names too many people. */
    private const int MIN_SOUND = 3;

    /** A date known only roughly ("about") also matches this many years either side. */
    private const int ABOUT = 5;

    /** @return Builder<Memorial> */
    public function query(string $text, ?int $district = null, ?int $upazila = null, ?int $union = null, string $village = ''): Builder
    {
        $phrase = LifePhrase::read($text, (int) now()->setTimezone(config('app.display_timezone'))->year);
        $villageWords = SoundKey::words(trim($village.' '.$phrase->village));

        $query = Memorial::query()->publiclyListed();

        if ($phrase->isEmpty() && $villageWords === [] && $district === null) {
            return $query->whereRaw('false');
        }

        $query
            ->when($district !== null, fn (Builder $q) => $q->where('district_id', $district))
            ->when($upazila !== null, fn (Builder $q) => $q->where('upazila_id', $upazila))
            ->when($union !== null, fn (Builder $q) => $q->where('union_id', $union))
            ->when($phrase->died !== null, fn (Builder $q) => self::year($q, 'death', $phrase->died))
            ->when($phrase->born !== null, fn (Builder $q) => self::year($q, 'birth', $phrase->born))
            ->when($phrase->either !== null, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => self::year($q, 'birth', $phrase->either))
                ->orWhere(fn (Builder $q) => self::year($q, 'death', $phrase->either))))
            ->when($phrase->age !== null, fn (Builder $q) => $q->whereNotNull('birth_year')->whereNotNull('death_year')
                ->whereRaw('death_year - birth_year between ? and ?', $phrase->age));

        foreach ($phrase->name as $word) {
            self::begins($query, 'name', $word);
        }

        foreach ($villageWords as $word) {
            self::begins($query, 'village', $word);
        }

        $first = $phrase->name[0] ?? null;

        return $query
            ->when($first !== null, fn (Builder $q) => $q->orderByRaw('case when name_words like ? then 0 else 1 end', ['% '.$first.'%']))
            ->orderBy('name_bn')->orderBy('id');
    }

    /**
     * A word of the name (or village) begins with the typed word, or sounds like it begins so.
     * Typed words hold only letters and digits (SoundKey::words), so LIKE needs no escaping.
     *
     * @param  Builder<Memorial>  $query
     */
    private static function begins(Builder $query, string $field, string $word): void
    {
        $sound = SoundKey::bare($word);

        $query->where(fn (Builder $q) => $q->where("{$field}_words", 'like', '% '.$word.'%')
            ->when(strlen($sound) >= self::MIN_SOUND, fn (Builder $q) => $q->orWhere("{$field}_sounds", 'like', '% '.$sound.'%')));
    }

    /**
     * The year is in the range, or near it when the page knows the date only roughly. The two
     * widenings do not add up: a search already "around" a year gives a rough date no more.
     *
     * @param  Builder<Memorial>  $query
     * @param  array{0: int, 1: int}  $range
     */
    private static function year(Builder $query, string $event, array $range): void
    {
        $more = max(0, self::ABOUT - intdiv($range[1] - $range[0], 2));

        $query->where(fn (Builder $q) => $q->whereBetween("{$event}_year", $range)
            ->orWhere(fn (Builder $q) => $q->where("{$event}_precision", DatePrecision::About)
                ->whereBetween("{$event}_year", [$range[0] - $more, $range[1] + $more])));
    }
}
