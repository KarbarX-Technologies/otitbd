<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The life story, and the year the page's costs are paid until ("funded until"). How that year
 * is worked out waits on OPEN 3 and 4 in docs/decisions.md; the page shows it only when set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memorials', function (Blueprint $table) {
            $table->text('story')->nullable()->after('village');
            $table->smallInteger('funded_until')->nullable()->after('living_consent_at');
        });
    }

    public function down(): void
    {
        Schema::table('memorials', function (Blueprint $table) {
            $table->dropColumn(['story', 'funded_until']);
        });
    }
};
