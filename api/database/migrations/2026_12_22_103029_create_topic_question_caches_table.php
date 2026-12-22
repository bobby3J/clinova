<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One cached pool of generated questions per topic, reused across every
     * student's "generate a practice set" request within the cache's TTL
     * (see GeneratePracticeSetAction) instead of calling the question
     * generator fresh every time — Gemini's free tier has a hard daily cap
     * on generateContent calls, and one call per request across every
     * student exhausted it within a day.
     */
    public function up(): void
    {
        Schema::create('topic_question_caches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('questions');
            $table->timestamp('generated_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('topic_question_caches');
    }
};
