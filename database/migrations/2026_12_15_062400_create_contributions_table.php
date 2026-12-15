<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gifts sent by bKash or bank transfer, with no payment gateway: the giver reports the
 * transaction and an admin checks it against the statement. Only approved gifts reach the
 * public ledger. A page's gift has memorial_id; without it the gift is for the general fund.
 * A transaction id may be claimed once, unless that claim was declined.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memorial_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 10);
            $table->string('sender_phone', 20)->nullable();
            $table->unsignedBigInteger('amount_paisa');
            $table->string('transaction_id', 40);
            $table->string('donor_name', 80)->nullable();
            $table->boolean('show_name')->default(false);
            $table->string('status', 10)->default('pending')->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('receipt_disk', 10)->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_mime', 60)->nullable();
            $table->timestamp('receipt_uploaded_at')->nullable();
            $table->timestamps();
        });

        DB::statement("create unique index contributions_transaction_unique on contributions (method, transaction_id) where status <> 'declined'");
    }

    public function down(): void
    {
        Schema::dropIfExists('contributions');
    }
};
