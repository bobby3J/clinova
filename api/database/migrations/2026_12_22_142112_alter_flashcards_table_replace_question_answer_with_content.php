<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('flashcards', function (Blueprint $table) {
            $table->text('content')->nullable()->after('deck_id');
        });

        DB::statement("UPDATE flashcards SET content = question || ' ' || answer");

        Schema::table('flashcards', function (Blueprint $table) {
            $table->text('content')->nullable(false)->change();
            $table->dropColumn(['question', 'answer']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('flashcards', function (Blueprint $table) {
            $table->text('question')->nullable()->after('deck_id');
            $table->text('answer')->nullable()->after('question');
        });

        DB::statement('UPDATE flashcards SET question = content, answer = content');

        Schema::table('flashcards', function (Blueprint $table) {
            $table->text('question')->nullable(false)->change();
            $table->text('answer')->nullable(false)->change();
            $table->dropColumn('content');
        });
    }
};
