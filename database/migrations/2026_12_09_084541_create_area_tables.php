<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bangladesh areas: district > upazila (or city thana) > union. Reference data,
 * loaded by AreaSeeder from database/data/bd_areas.php. Villages are typed, not listed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('districts', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name_en', 60);
            $table->string('name_bn', 60);
            $table->string('division', 30);
            $table->decimal('lat', 9, 6)->nullable();
            $table->decimal('lng', 9, 6)->nullable();
            $table->jsonb('aliases')->default('[]');
        });

        Schema::create('upazilas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('district_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 80);
            $table->string('name_en', 80);
            $table->string('name_bn', 80);
            $table->decimal('lat', 9, 6)->nullable();
            $table->decimal('lng', 9, 6)->nullable();
            $table->jsonb('aliases')->default('[]');
            $table->string('outline_key', 120)->nullable();
            $table->unique(['district_id', 'slug']);
        });

        Schema::create('unions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upazila_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 80);
            $table->string('name_en', 80);
            $table->string('name_bn', 80);
            $table->decimal('lat', 9, 6)->nullable();
            $table->decimal('lng', 9, 6)->nullable();
            $table->unique(['upazila_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unions');
        Schema::dropIfExists('upazilas');
        Schema::dropIfExists('districts');
    }
};
