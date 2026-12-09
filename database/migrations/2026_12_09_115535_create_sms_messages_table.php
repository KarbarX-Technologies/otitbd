<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every SMS sent, with what it cost, so the public cost ledger can show SMS spending.
 * The message text is not kept (a sign-in code must not outlive its use).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20);
            $table->string('event', 30);
            $table->string('status', 20);
            $table->unsignedInteger('cost_paisa')->default(0);
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_messages');
    }
};
