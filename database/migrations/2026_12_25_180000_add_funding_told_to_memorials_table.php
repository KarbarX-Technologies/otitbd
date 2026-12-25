<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What the owner was last told about the page's funding (FundingStage), so each email goes once. */
    public function up(): void
    {
        Schema::table('memorials', function (Blueprint $table) {
            $table->string('funding_told', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('memorials', function (Blueprint $table) {
            $table->dropColumn('funding_told');
        });
    }
};
