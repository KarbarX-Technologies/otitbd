<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A memorial page: the minimum the search needs (decided 2026-12-09). Photos, story,
 * messages and the family graph come in their own migrations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memorials', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('name_bn');
            $table->string('name_en')->nullable();

            // Dates keep how exactly they are known; a year or "about" date is stored as 1 January.
            $table->date('birth_date')->nullable();
            $table->string('birth_precision', 8)->nullable();
            $table->smallInteger('birth_year')->nullable()->storedAs('extract(year from birth_date)::smallint');
            $table->date('death_date')->nullable();
            $table->string('death_precision', 8)->nullable();
            $table->smallInteger('death_year')->nullable()->storedAs('extract(year from death_date)::smallint');

            $table->foreignId('district_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('upazila_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('union_id')->nullable()->constrained()->nullOnDelete();
            $table->string('village')->nullable();

            // public, family or link. A new page is family-only until the family says otherwise.
            $table->string('visibility', 8)->default('family');
            $table->string('link_token', 64)->unique();
            // A living person's page is never listed without their consent.
            $table->boolean('is_living')->default(false);
            $table->timestamp('living_consent_at')->nullable();

            // Kept by the model on save, for search: " word word " and " sound sound ".
            $table->text('name_words')->default('');
            $table->text('name_sounds')->default('');
            $table->text('village_words')->default('');
            $table->text('village_sounds')->default('');

            $table->timestamps();

            $table->index(['visibility', 'district_id', 'upazila_id', 'union_id']);
            $table->index(['visibility', 'death_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memorials');
    }
};
