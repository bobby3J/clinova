<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lets GeneratePracticeSetAction tell a genuine Gemini result apart
     * from a TemplateQuestionGenerator fallback one — a fallback (e.g.
     * Gemini's free-tier daily quota exhausted) gets a much shorter TTL so
     * the topic retries Gemini again soon instead of being stuck serving
     * low-quality fallback content for the full cache window.
     */
    public function up(): void
    {
        Schema::table('topic_question_caches', function (Blueprint $table) {
            $table->boolean('from_ai')->default(false)->after('questions');
        });
    }

    public function down(): void
    {
        Schema::table('topic_question_caches', function (Blueprint $table) {
            $table->dropColumn('from_ai');
        });
    }
};
