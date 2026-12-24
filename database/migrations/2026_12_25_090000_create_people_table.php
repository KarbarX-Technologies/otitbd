<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Everyone in a family tree, living or passed away. A memorial page is optional. */
    public function up(): void
    {
        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 26)->unique();
            // The page they were added from; its family looks after the entry.
            $table->foreignId('home_memorial_id')->index()->constrained('memorials')->cascadeOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('memorial_id')->nullable()->unique()->constrained()->nullOnDelete();
            // The account this person is; only that person sets it.
            $table->foreignId('user_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('name_bn', 120);
            $table->string('name_en', 120)->nullable();
            $table->string('gender', 6)->nullable();
            // No default: living or not is never guessed.
            $table->boolean('is_living');
            $table->smallInteger('birth_year')->nullable();
            $table->boolean('birth_about')->default(false);
            $table->smallInteger('death_year')->nullable();
            $table->boolean('death_about')->default(false);
            $table->timestamps();

            // Once in each page's tree: someone may be in their father's side and their mother's.
            $table->unique(['home_memorial_id', 'user_id']);
        });

        Schema::create('family_links', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10);
            $table->foreignId('from_person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('to_person_id')->index()->constrained('people')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['from_person_id', 'to_person_id', 'type']);
        });

        // Two entries for one person. Nothing uses it until "finding and merging repeats" is built.
        Schema::create('person_merge_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('duplicate_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10);
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_merge_requests');
        Schema::dropIfExists('family_links');
        Schema::dropIfExists('people');
    }
};
