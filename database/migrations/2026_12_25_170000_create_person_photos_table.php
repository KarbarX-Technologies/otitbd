<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The photo of someone in a family tree, seen by the family only. Kept apart from media, so it
     * can never become part of a memorial page.
     */
    public function up(): void
    {
        Schema::create('person_photos', function (Blueprint $table) {
            $table->id();
            // More than one row only while a new photo is on its way.
            $table->foreignId('person_id')->index()->constrained('people')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12);
            $table->string('disk', 10);
            $table->string('upload_path', 120)->nullable();
            $table->string('path', 120)->nullable();
            $table->unsignedInteger('size_bytes')->nullable();
            $table->string('error', 30)->nullable();
            $table->timestamps();

            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_photos');
    }
};
