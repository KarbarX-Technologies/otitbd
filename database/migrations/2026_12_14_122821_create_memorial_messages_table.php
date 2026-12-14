<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Messages of remembrance from visitors. A message is shown only once the family has
     * approved it (approved_at set); a rejected message is deleted, not kept.
     */
    public function up(): void
    {
        Schema::create('memorial_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memorial_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author_name', 80);
            $table->text('body');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['memorial_id', 'approved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memorial_messages');
    }
};
