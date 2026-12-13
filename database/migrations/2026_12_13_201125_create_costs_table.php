<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every bill OtitBD pays (storage, server, domain, payment fees...), shown in the public
 * cost ledger. SMS is not entered here: each SMS already records its cost in sms_messages.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('costs', function (Blueprint $table) {
            $table->id();
            $table->string('category', 30);
            $table->unsignedBigInteger('amount_paisa');
            $table->date('spent_on')->index();
            $table->string('note', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('costs');
    }
};
