<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An invitation may say "you are this person".
        Schema::table('memorial_invites', function (Blueprint $table) {
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('kin_words', 10)->nullable();
        });
        // When a new member answered the one question about their mother's side.
        Schema::table('memorial_members', function (Blueprint $table) {
            $table->timestamp('asked_side_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('memorial_invites', fn (Blueprint $table) => $table->dropConstrainedForeignId('person_id'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('kin_words'));
        Schema::table('memorial_members', fn (Blueprint $table) => $table->dropColumn('asked_side_at'));
    }
};
