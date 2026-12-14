<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An heir (or the owner) telling us that the person of an own page has died. Nothing on
     * the page changes until an admin approves; then the reporter becomes its owner.
     */
    public function up(): void
    {
        Schema::create('death_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memorial_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('death_date');
            $table->string('death_precision', 8);
            $table->text('note')->nullable();
            // pending, approved or declined
            $table->string('status', 10)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'id']);
        });

        // One waiting report per page.
        DB::statement("CREATE UNIQUE INDEX death_reports_one_pending ON death_reports (memorial_id) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('death_reports');
    }
};
