<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Everything already on a page stays visible to everyone. From now on a row that does not
     * say is waiting, so a mistake hides a photo instead of showing it.
     */
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->string('audience', 10)->default('everyone')->after('status');
        });
        Schema::table('media', function (Blueprint $table) {
            $table->string('audience', 10)->default('waiting')->change();
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn('audience');
        });
    }
};
