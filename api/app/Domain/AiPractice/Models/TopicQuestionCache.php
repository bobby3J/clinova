<?php

namespace App\Domain\AiPractice\Models;

use App\Domain\StudyLibrary\Models\Topic;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per topic — a cached pool of whatever QuestionGenerator last
 * produced for it, reused by GeneratePracticeSetAction across every
 * student's request until the TTL it defines expires. See that Action for
 * why this cache exists at all (Gemini's free-tier daily quota).
 */
#[Fillable(['topic_id', 'questions', 'generated_at'])]
class TopicQuestionCache extends Model
{
    protected function casts(): array
    {
        return [
            'questions' => 'array',
            'generated_at' => 'datetime',
        ];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }
}
