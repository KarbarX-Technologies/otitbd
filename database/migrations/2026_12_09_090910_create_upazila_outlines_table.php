<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each upazila's border, so the "my area" button places a phone's position in the upazila it
 * lies inside. Kept apart from upazilas so everyday reads never carry the border. The box
 * around it narrows the search to a few rows before the exact inside-the-border test.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('upazila_outlines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upazila_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('min_lat', 9, 6);
            $table->decimal('max_lat', 9, 6);
            $table->decimal('min_lng', 9, 6);
            $table->decimal('max_lng', 9, 6);
            // GeoJSON MultiPolygon coordinates: polygons → rings → [longitude, latitude].
            $table->jsonb('polygons');

            $table->index(['min_lat', 'max_lat', 'min_lng', 'max_lng']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('upazila_outlines');
    }
};
