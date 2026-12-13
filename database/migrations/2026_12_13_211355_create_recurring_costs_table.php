<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A bill that comes back every month or year (server, domain...). A daily job copies it
 * into the costs table on each due date, so the public ledger stays complete on its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_costs', function (Blueprint $table) {
            $table->id();
            $table->string('category', 30);
            $table->unsignedBigInteger('amount_paisa');
            $table->string('every', 10);
            $table->date('next_due_on')->index();
            $table->string('note', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_costs');
    }
};
