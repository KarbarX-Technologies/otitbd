<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Private guest lists: whom someone invited to a wedding. Phone numbers are never copied here. */
    public function up(): void
    {
        Schema::create('occasions', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 26)->unique();
            // The only person who may see it.
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            // The page in whose tree the guests are picked.
            $table->foreignId('memorial_id')->index()->constrained()->cascadeOnDelete();
            // Encrypted, as the note is.
            $table->text('name');
            $table->date('held_on')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('occasion_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('occasion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->index()->constrained('people')->cascadeOnDelete();
            $table->text('note')->nullable();
            $table->boolean('came')->default(false);
            $table->timestamps();

            $table->unique(['occasion_id', 'person_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('occasion_guests');
        Schema::dropIfExists('occasions');
    }
};
