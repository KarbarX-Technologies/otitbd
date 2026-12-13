<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which repeating bill a cost came from. Deleting the repeating bill keeps its past
 * entries. One repeating bill can add only one entry per date, enforced by the database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('costs', function (Blueprint $table) {
            $table->foreignId('recurring_cost_id')->nullable()->constrained()->nullOnDelete();
            $table->unique(['recurring_cost_id', 'spent_on']);
        });
    }

    public function down(): void
    {
        Schema::table('costs', function (Blueprint $table) {
            $table->dropUnique(['recurring_cost_id', 'spent_on']);
            $table->dropConstrainedForeignId('recurring_cost_id');
        });
    }
};
