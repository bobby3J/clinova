<?php

namespace App\Domain\AiPractice\Http\Controllers;

use App\Domain\AiPractice\Models\TopicQuestionCache;
use App\Http\Controllers\Controller;

/**
 * Temporary, one-off trigger to drop a topic's cached question set on
 * Render's free tier, which has no shell access. Delete this controller and
 * its route once the current verification pass is done.
 */
class ClearTopicQuestionCacheController extends Controller
{
    public function __invoke(int $topic)
    {
        $deleted = TopicQuestionCache::where('topic_id', $topic)->delete();

        return response()->json(['deleted' => $deleted]);
    }
}
