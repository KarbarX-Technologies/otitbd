<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The account holder a page is about: set when someone prepares their own page while
     * alive. One page per person; it stays linked after their death.
     */
    public function up(): void
    {
        Schema::table('memorials', function (Blueprint $table) {
            $table->foreignId('subject_user_id')->nullable()->unique()->after('owner_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('memorials', function (Blueprint $table) {
            $table->dropConstrainedForeignId('subject_user_id');
        });
    }
};
