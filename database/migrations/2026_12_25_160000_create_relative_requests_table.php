<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** "How are we related?", asked by phone number. asked_id is empty when nobody was asked; the asker is never told which. */
    public function up(): void
    {
        Schema::create('relative_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asker_id')->constrained('users')->cascadeOnDelete();
            // Not deleted with the account asked: a row that vanishes would say there was one.
            $table->foreignId('asked_id')->nullable()->index()->constrained('users')->nullOnDelete();
            // Encrypted; only for the asker's own list, and only for 30 days.
            $table->text('phone')->nullable();
            $table->string('status', 16);
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
            $table->index(['asker_id', 'created_at']);
        });
        // Since when nobody may ask them by number. Empty: relatives may.
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('phone_asks_off_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('phone_asks_off_at'));
        Schema::dropIfExists('relative_requests');
    }
};
