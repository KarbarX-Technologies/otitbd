<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who made a photo and under which licence, with a link to where it came from. Shown under
 * the photo; a CC BY or CC BY-SA licence requires it. Empty for a family's own photos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->string('credit', 200)->nullable()->after('caption');
            $table->string('credit_url', 300)->nullable()->after('credit');
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn(['credit', 'credit_url']);
        });
    }
};
