<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A claim: someone not named as an heir says a living person has died. They cannot see
     * which page is theirs, so the claim names the person and their phone, and an admin
     * finds the page (memorial_id stays empty until then).
     */
    public function up(): void
    {
        Schema::table('death_reports', function (Blueprint $table) {
            $table->foreignId('memorial_id')->nullable()->change();
            $table->boolean('is_claim')->default(false)->after('reporter_id');
            $table->string('claimed_name', 120)->nullable()->after('is_claim');
            $table->string('claimed_phone', 16)->nullable()->after('claimed_name');
            $table->string('relation', 80)->nullable()->after('claimed_phone');
        });
    }

    public function down(): void
    {
        Schema::table('death_reports', function (Blueprint $table) {
            $table->dropColumn(['is_claim', 'claimed_name', 'claimed_phone', 'relation']);
        });
    }
};
