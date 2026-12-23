<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Every change of a page's owner, asked for or done: who, from, to, when and why. */
    public function up(): void
    {
        Schema::create('memorial_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memorial_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('to_phone', 16)->nullable()->index();
            $table->string('kind', 10);
            $table->string('status', 10);
            $table->string('cause', 12)->nullable();
            $table->text('reason')->nullable();
            $table->string('owner_answer', 10)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['to_user_id', 'status']);
        });

        // One offer and one request at a time for a page, however many taps arrive together.
        DB::statement("CREATE UNIQUE INDEX memorial_transfers_one_pending ON memorial_transfers (memorial_id, kind) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('memorial_transfers');
    }
};
