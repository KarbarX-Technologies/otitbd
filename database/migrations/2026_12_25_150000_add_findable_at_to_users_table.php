<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Since when relatives in joined families may find this person by name. Empty: they may not, as for everyone at first. */
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('findable_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('findable_at'));
    }
};
