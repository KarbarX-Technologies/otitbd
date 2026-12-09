<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The code itself, encrypted, so the admin OTP log can show it on a developer's own
 * machine. Filled only when the app runs locally; on the live site it stays empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('otp_codes', function (Blueprint $table) {
            $table->text('code_encrypted')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('otp_codes', function (Blueprint $table) {
            $table->dropColumn('code_encrypted');
        });
    }
};
