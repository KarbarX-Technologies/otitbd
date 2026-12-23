<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Relatives' own memories on a page, one each; waiting until the owner decides who sees it. */
    public function up(): void
    {
        Schema::create('memorial_stories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memorial_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            // Copied, so the story is still signed after its writer leaves the family.
            $table->string('author_name')->nullable();
            $table->string('author_relation', 40)->nullable();
            $table->boolean('show_name')->default(false);
            $table->string('audience', 10)->default('waiting');
            $table->timestamps();

            $table->unique(['memorial_id', 'user_id']);
            $table->index(['memorial_id', 'audience']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memorial_stories');
    }
};
