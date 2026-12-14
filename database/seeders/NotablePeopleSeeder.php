<?php

namespace Database\Seeders;

use App\Models\District;
use App\Models\Memorial;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Adds the বরেণ্য pages from database/data/notable_people.php. A page that already exists (by
 * slug) gets the new field, story and sources only if nobody has edited it since it was seeded
 * (updated_at still equals created_at), so edits made on the admin panel are never overwritten.
 * Run after AreaSeeder: php artisan db:seed --class=NotablePeopleSeeder
 */
class NotablePeopleSeeder extends Seeder
{
    public function run(): void
    {
        /** @var list<array{slug: string, name_bn: string, name_en: string, field: string, born: array{0: string, 1: string}, died: array{0: string, 1: string}, district: string, village: ?string, story: string, photo: array{file: string, credit: string, url: string}|null, sources: list<array{title: string, url: string}>, groups?: list<string>, links?: list<array{slug: string, relation: string}>}> $people */
        $people = require database_path('data/notable_people.php');
        $districts = District::query()->pluck('id', 'slug');

        DB::transaction(function () use ($people, $districts): void {
            foreach ($people as $person) {
                $memorial = Memorial::query()->firstOrCreate(['slug' => $person['slug']], [
                    'name_bn' => $person['name_bn'],
                    'name_en' => $person['name_en'],
                    'notable_field' => $person['field'],
                    'birth_date' => self::date($person['born'][0]),
                    'birth_precision' => $person['born'][1],
                    'death_date' => self::date($person['died'][0]),
                    'death_precision' => $person['died'][1],
                    'district_id' => $districts[$person['district']] ?? null,
                    'village' => $person['village'],
                    'story' => $person['story'],
                    'sources' => $person['sources'],
                    'visibility' => 'public',
                    'show_on_anniversary' => true,
                    'is_living' => false,
                    'owner_id' => null,
                ]);

                /* Groups and relations come only from the data file; admins do not edit them. */
                $memorial->fill([
                    'notable_groups' => ($person['groups'] ?? []) ?: null,
                    'notable_links' => ($person['links'] ?? []) ?: null,
                ]);

                if (! $memorial->wasRecentlyCreated && $memorial->updated_at?->equalTo($memorial->created_at)) {
                    /* Never edited since it was seeded: bring its text up to date. */
                    $memorial->fill([
                        'notable_field' => $person['field'],
                        'story' => $person['story'],
                        'sources' => $person['sources'],
                    ]);
                }

                /* Keeps updated_at, so a page nobody edited stays marked unedited. */
                $memorial->timestamps = false;
                $memorial->save();
            }
        });
    }

    /** A year alone is kept as 1 January, as the forms do. */
    private static function date(string $value): string
    {
        return strlen($value) === 4 ? $value.'-01-01' : $value;
    }
}
