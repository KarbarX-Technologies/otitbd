<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the family lets the page appear in "আজ স্মরণে" on the birth and death anniversaries.
 * Off until the family turns it on (decided 2026-12-09).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memorials', function (Blueprint $table) {
            $table->boolean('show_on_anniversary')->default(false)->after('visibility');
        });
    }

    public function down(): void
    {
        Schema::table('memorials', function (Blueprint $table) {
            $table->dropColumn('show_on_anniversary');
        });
    }
};
