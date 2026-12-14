<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Papers and photos sent with a claim (a death certificate, for example). Kept private
     * (the R2 backup bucket, `claims/`), opened only by admins, deleted 30 days after the
     * claim is decided.
     */
    public function up(): void
    {
        Schema::create('death_report_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('death_report_id')->constrained()->cascadeOnDelete();
            // "r2" (the backup bucket) or "local" (off the live site only).
            $table->string('disk', 8);
            $table->string('path');
            $table->string('name', 200);
            $table->string('mime', 80);
            $table->unsignedBigInteger('size_bytes')->default(0);
            // Set once the file is checked as there; unfinished uploads are pruned.
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('death_report_files');
    }
};
