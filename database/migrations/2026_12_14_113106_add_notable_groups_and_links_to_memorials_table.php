<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * বরেণ্য groups (for example the seven বীরশ্রেষ্ঠ) and named relations between বরেণ্য pages
     * (for example teacher and student). Set from database/data/notable_people.php.
     */
    public function up(): void
    {
        Schema::table('memorials', function (Blueprint $table) {
            $table->jsonb('notable_groups')->nullable();
            $table->jsonb('notable_links')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('memorials', function (Blueprint $table) {
            $table->dropColumn(['notable_groups', 'notable_links']);
        });
    }
};
