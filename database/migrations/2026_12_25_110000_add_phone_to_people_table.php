<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A living relative's number (E.164), encrypted, for the family of the page they were added from. */
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->text('phone')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('people', fn (Blueprint $table) => $table->dropColumn('phone'));
    }
};
