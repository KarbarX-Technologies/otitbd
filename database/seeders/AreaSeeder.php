<?php

namespace Database\Seeders;

use App\Models\District;
use App\Models\Upazila;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Loads Bangladesh districts, upazilas and unions from database/data/bd_areas.php.
 * Safe to run again: rows are matched by slug and updated, never duplicated.
 * Run in every environment: php artisan db:seed --class=AreaSeeder
 */
class AreaSeeder extends Seeder
{
    public function run(): void
    {
        /** @var list<array<string, mixed>> $districts */
        $districts = require database_path('data/bd_areas.php');

        DB::transaction(function () use ($districts): void {
            foreach ($districts as $district) {
                $districtId = District::query()->updateOrCreate(['slug' => $district['slug']], [
                    'name_en' => $district['name_en'],
                    'name_bn' => $district['name_bn'],
                    'division' => $district['division'],
                    'lat' => $district['lat'],
                    'lng' => $district['lng'],
                    'aliases' => $district['aliases'],
                ])->id;

                foreach ($district['upazilas'] as $upazila) {
                    $upazilaId = Upazila::query()->updateOrCreate(['district_id' => $districtId, 'slug' => $upazila['slug']], [
                        'name_en' => $upazila['name_en'],
                        'name_bn' => $upazila['name_bn'],
                        'lat' => $upazila['lat'],
                        'lng' => $upazila['lng'],
                        'aliases' => $upazila['aliases'],
                        'outline_key' => $upazila['outline'],
                    ])->id;

                    $rows = array_map(fn (array $union): array => [
                        'upazila_id' => $upazilaId,
                        'slug' => Str::slug($union[0]),
                        'name_en' => $union[0],
                        'name_bn' => $union[1],
                        'lat' => $union[2],
                        'lng' => $union[3],
                    ], $upazila['unions']);

                    DB::table('unions')->upsert($rows, ['upazila_id', 'slug'], ['name_en', 'name_bn', 'lat', 'lng']);
                }
            }

            $this->addNewUpazilas();
            $this->loadOutlines();
        });
    }

    /** Upazila borders (database/data/upazila_outlines.json), matched by outline_key. */
    private function loadOutlines(): void
    {
        /** @var array{upazilas: array<string, list<list<list<array{0: float, 1: float}>>>>} $file */
        $file = json_decode((string) file_get_contents(database_path('data/upazila_outlines.json')), true, flags: JSON_THROW_ON_ERROR);
        $ids = Upazila::query()->whereNotNull('outline_key')->pluck('id', 'outline_key');
        $rows = [];

        foreach ($file['upazilas'] as $key => $polygons) {
            if (! isset($ids[$key])) {
                continue;
            }

            $outer = array_merge(...array_map(fn (array $rings): array => $rings[0], $polygons));
            $lngs = array_column($outer, 0);
            $lats = array_column($outer, 1);

            $rows[] = [
                'upazila_id' => $ids[$key],
                'min_lat' => min($lats), 'max_lat' => max($lats),
                'min_lng' => min($lngs), 'max_lng' => max($lngs),
                'polygons' => json_encode($polygons, JSON_THROW_ON_ERROR),
            ];
        }

        foreach (array_chunk($rows, 50) as $chunk) {
            DB::table('upazila_outlines')->upsert($chunk, ['upazila_id'], ['min_lat', 'max_lat', 'min_lng', 'max_lng', 'polygons']);
        }
    }

    /**
     * Upazilas created in 2026 (database/data/bd_areas_2026.php): create each one and move its
     * unions out of the parent. The base load above puts those unions back under the parent on
     * every run, so moving them again here keeps a re-run correct.
     */
    private function addNewUpazilas(): void
    {
        /** @var list<array{district: string, parent: string, slug: string, name_en: string, name_bn: string, unions: list<string>, new_unions: list<array{0: string, 1: string}>}> $patches */
        $patches = require database_path('data/bd_areas_2026.php');

        foreach ($patches as $patch) {
            $district = District::query()->where('slug', $patch['district'])->sole();
            $parent = $district->upazilas()->where('slug', $patch['parent'])->sole();

            $upazila = Upazila::query()->updateOrCreate(['district_id' => $district->id, 'slug' => $patch['slug']], [
                'name_en' => $patch['name_en'],
                'name_bn' => $patch['name_bn'],
                'aliases' => [],
            ]);

            $parentUnions = DB::table('unions')->where('upazila_id', $parent->id)->get(['id', 'slug', 'name_bn'])
                ->keyBy(fn (object $union): string => self::same($union->name_bn));

            foreach ($patch['unions'] as $name) {
                $moving = $parentUnions->get(self::same($name));

                if ($moving === null) {
                    continue; /* already moved on an earlier run */
                }

                DB::table('unions')->where('upazila_id', $upazila->id)->where('slug', $moving->slug)->delete();
                DB::table('unions')->where('id', $moving->id)->update(['upazila_id' => $upazila->id]);
            }

            foreach ($patch['new_unions'] as [$nameEn, $nameBn]) {
                DB::table('unions')->upsert([[
                    'upazila_id' => $upazila->id, 'slug' => Str::slug($nameEn), 'name_en' => $nameEn, 'name_bn' => $nameBn,
                ]], ['upazila_id', 'slug'], ['name_en', 'name_bn']);
            }

            $missing = array_diff(
                array_map(self::same(...), $patch['unions']),
                DB::table('unions')->where('upazila_id', $upazila->id)->pluck('name_bn')->map(self::same(...))->all(),
            );

            if ($missing !== []) {
                throw new \RuntimeException("{$patch['name_en']}: unions not found under {$patch['parent']}: ".implode(', ', $missing));
            }

            /* Its centre: the middle of its unions' points, for the "near me" fallback. */
            $centre = DB::table('unions')->where('upazila_id', $upazila->id)->whereNotNull('lat')
                ->selectRaw('avg(lat) as lat, avg(lng) as lng')->first();
            $upazila->update(['lat' => $centre?->lat, 'lng' => $centre?->lng]);
        }
    }

    /** One spelling for comparing Bangla names: য়, ড় and ঢ় are saved both as one sign and as letter + dot. */
    private static function same(string $name): string
    {
        return (string) \Normalizer::normalize(trim($name), \Normalizer::FORM_C);
    }
}
