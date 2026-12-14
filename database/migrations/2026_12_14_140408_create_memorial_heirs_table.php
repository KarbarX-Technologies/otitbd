<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The heirs a person names on their own page while alive, by phone (E.164). After the
     * death, an heir signs in with that number to report it. Seen by the owner alone.
     */
    public function up(): void
    {
        Schema::create('memorial_heirs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memorial_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 16)->index();
            $table->string('note', 80)->nullable();
            $table->timestamps();

            $table->unique(['memorial_id', 'phone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memorial_heirs');
    }
};
