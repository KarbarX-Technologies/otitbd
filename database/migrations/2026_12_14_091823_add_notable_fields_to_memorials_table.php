<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * বরেণ্য (decided 2026-12-14): a notable person's page is an ordinary page with a field
 * (writer, scientist ...) and its sources. Empty field: a family's page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memorials', function (Blueprint $table) {
            $table->string('notable_field', 24)->nullable()->after('show_on_anniversary')->index();
            $table->json('sources')->nullable()->after('notable_field');
        });
    }

    public function down(): void
    {
        Schema::table('memorials', function (Blueprint $table) {
            $table->dropColumn(['notable_field', 'sources']);
        });
    }
};
