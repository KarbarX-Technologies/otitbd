<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Two families' trees are joined in one person: asked by a link, so the other entry is not known at first. */
    public function up(): void
    {
        Schema::table('person_merge_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('duplicate_id')->nullable()->change();
            // Only a hash of the link's secret; empty once it is used.
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestamp('expires_at')->nullable();
            // A father, mother or spouse said to be the same is decided and undone with the request it came with.
            $table->foreignId('part_of_id')->nullable()->index()->constrained('person_merge_requests')->cascadeOnDelete();
            $table->index('person_id');
            $table->index('duplicate_id');
        });
    }

    public function down(): void
    {
        DB::table('person_merge_requests')->whereNull('duplicate_id')->delete();
        Schema::table('person_merge_requests', function (Blueprint $table) {
            $table->dropIndex(['person_id']);
            $table->dropIndex(['duplicate_id']);
            $table->dropConstrainedForeignId('part_of_id');
            $table->dropColumn(['token_hash', 'expires_at']);
            $table->unsignedBigInteger('duplicate_id')->nullable(false)->change();
        });
    }
};
