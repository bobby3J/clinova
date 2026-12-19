<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('flashcard_decks', function (Blueprint $table) {
            // Marks "the" deck GenerateFlashcardsForMaterialAction appends
            // to for a given topic — a dedicated flag rather than matching
            // on title text, which an admin could rename or which could
            // collide with a deck they created by hand.
            $table->boolean('is_auto_generated')->default(false)->after('created_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('flashcard_decks', function (Blueprint $table) {
            $table->dropColumn('is_auto_generated');
        });
    }
};
