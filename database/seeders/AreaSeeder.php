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
        });
    }
}
