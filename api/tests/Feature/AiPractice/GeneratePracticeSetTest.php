<?php

namespace Tests\Feature\AiPractice;

use App\Domain\AiPractice\Contracts\QuestionGenerator;
use App\Domain\AiPractice\Models\TopicQuestionCache;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use App\Domain\StudyLibrary\Models\Topic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class GeneratePracticeSetTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    public function test_a_student_can_generate_a_practice_set_for_a_published_topic(): void
    {
        $topic = Topic::factory()->create();
        StudyMaterial::factory()->published()->create([
            'topic_id' => $topic->id,
            'type' => 'note',
            'body' => 'The normal adult resting heart rate ranges from sixty to one hundred beats per minute.',
        ]);

        $response = $this->actingAs($this->student())
            ->postJson('/api/ai-practice/sets', ['topic_id' => $topic->id]);

        $response->assertCreated();
        $this->assertSame($topic->id, $response->json('data.topic_id'));
        $this->assertCount(1, $response->json('data.questions'));
        $this->assertCount(4, $response->json('data.questions.0.options'));
        // Nothing answered yet — correct_option/explanation stay hidden,
        // same conditional-field pattern StudyMaterialResource already
        // uses for admin-only fields.
        $this->assertArrayNotHasKey('correct_option', $response->json('data.questions.0'));
        $this->assertArrayNotHasKey('explanation', $response->json('data.questions.0'));
    }

    public function test_generating_a_set_fails_with_no_published_materials(): void
    {
        $topic = Topic::factory()->create();
        StudyMaterial::factory()->create(['topic_id' => $topic->id]); // stays draft

        $this->actingAs($this->student())
            ->postJson('/api/ai-practice/sets', ['topic_id' => $topic->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('topic_id');

        $this->assertDatabaseCount('ai_practice_sets', 0);
    }

    public function test_a_set_is_capped_at_50_questions_even_with_a_lot_of_material_text(): void
    {
        $topic = Topic::factory()->create();
        $sentences = collect(range(1, 60))
            ->map(fn ($i) => "This is test sentence number {$i} for cap verification purposes.")
            ->implode(' ');
        StudyMaterial::factory()->published()->create([
            'topic_id' => $topic->id,
            'type' => 'note',
            'body' => $sentences,
        ]);

        $response = $this->actingAs($this->student())
            ->postJson('/api/ai-practice/sets', ['topic_id' => $topic->id]);

        $response->assertCreated();
        $this->assertCount(50, $response->json('data.questions'));
    }

    public function test_a_single_material_can_produce_many_questions(): void
    {
        $topic = Topic::factory()->create();
        $sentences = collect(range(1, 10))
            ->map(fn ($i) => "This is test sentence number {$i} for multi question verification.")
            ->implode(' ');
        StudyMaterial::factory()->published()->create([
            'topic_id' => $topic->id,
            'type' => 'note',
            'body' => $sentences,
        ]);

        $response = $this->actingAs($this->student())
            ->postJson('/api/ai-practice/sets', ['topic_id' => $topic->id]);

        $response->assertCreated();
        $this->assertCount(10, $response->json('data.questions'));
    }

    public function test_generating_a_set_requires_a_real_topic(): void
    {
        $this->actingAs($this->student())
            ->postJson('/api/ai-practice/sets', ['topic_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('topic_id');
    }

    /**
     * video/audio materials (and any note/tip with no usable body text)
     * fall back to TemplateQuestionGenerator's type-identification
     * question rather than being skipped — confirms every published
     * material type actually produces a question, not just text-heavy
     * notes.
     */
    public function test_a_video_material_with_no_body_still_produces_a_question(): void
    {
        $topic = Topic::factory()->create();
        StudyMaterial::factory()->published()->create([
            'topic_id' => $topic->id,
            'type' => 'video',
            'body' => null,
            'url' => 'https://example.com/video.mp4',
        ]);

        $response = $this->actingAs($this->student())
            ->postJson('/api/ai-practice/sets', ['topic_id' => $topic->id]);

        $response->assertCreated();
        $this->assertCount(1, $response->json('data.questions'));
    }

    /**
     * Gemini's free tier has a hard daily cap on generateContent calls —
     * calling the generator fresh on every single request exhausted it
     * within a day across all students, silently falling back to the much
     * lower-quality TemplateQuestionGenerator for everyone. A second
     * request for the same topic must reuse the cached pool instead of
     * invoking the generator again.
     */
    public function test_a_second_request_for_the_same_topic_reuses_the_cached_questions(): void
    {
        $topic = Topic::factory()->create();
        StudyMaterial::factory()->published()->create([
            'topic_id' => $topic->id,
            'type' => 'note',
            'body' => 'The normal adult resting heart rate ranges from sixty to one hundred beats per minute.',
        ]);

        $fake = $this->countingFakeGenerator();
        $this->app->instance(QuestionGenerator::class, $fake);

        $student = $this->student();
        $this->actingAs($student)
            ->postJson('/api/ai-practice/sets', ['topic_id' => $topic->id])
            ->assertCreated();
        $this->actingAs($student)
            ->postJson('/api/ai-practice/sets', ['topic_id' => $topic->id])
            ->assertCreated();

        $this->assertSame(1, $fake->calls);
    }

    public function test_the_cache_is_refreshed_once_it_expires(): void
    {
        $topic = Topic::factory()->create();
        StudyMaterial::factory()->published()->create([
            'topic_id' => $topic->id,
            'type' => 'note',
            'body' => 'The normal adult resting heart rate ranges from sixty to one hundred beats per minute.',
        ]);

        $fake = $this->countingFakeGenerator();
        $this->app->instance(QuestionGenerator::class, $fake);

        $student = $this->student();
        $this->actingAs($student)
            ->postJson('/api/ai-practice/sets', ['topic_id' => $topic->id])
            ->assertCreated();

        TopicQuestionCache::where('topic_id', $topic->id)->update(['generated_at' => now()->subHours(25)]);

        $this->actingAs($student)
            ->postJson('/api/ai-practice/sets', ['topic_id' => $topic->id])
            ->assertCreated();

        $this->assertSame(2, $fake->calls);
    }

    /**
     * A fallback result (from_ai: false — Gemini's quota was likely still
     * exhausted) must not get the same 24-hour TTL as a genuine AI one —
     * otherwise a topic that happened to refresh while the quota was
     * exhausted would stay stuck serving template-generated content for a
     * full day even after the quota cleared.
     */
    public function test_a_fallback_result_is_retried_much_sooner_than_a_real_ai_one(): void
    {
        $topic = Topic::factory()->create();
        StudyMaterial::factory()->published()->create([
            'topic_id' => $topic->id,
            'type' => 'note',
            'body' => 'The normal adult resting heart rate ranges from sixty to one hundred beats per minute.',
        ]);

        $fake = $this->countingFakeGenerator(fromAi: false);
        $this->app->instance(QuestionGenerator::class, $fake);

        $student = $this->student();
        $this->actingAs($student)
            ->postJson('/api/ai-practice/sets', ['topic_id' => $topic->id])
            ->assertCreated();

        // Within the short fallback TTL — still reused, not re-generated.
        $this->actingAs($student)
            ->postJson('/api/ai-practice/sets', ['topic_id' => $topic->id])
            ->assertCreated();
        $this->assertSame(1, $fake->calls);

        // Past the short fallback TTL, but well within the 24-hour AI one —
        // a fallback result must still be treated as stale here.
        TopicQuestionCache::where('topic_id', $topic->id)->update(['generated_at' => now()->subHours(2)]);

        $this->actingAs($student)
            ->postJson('/api/ai-practice/sets', ['topic_id' => $topic->id])
            ->assertCreated();
        $this->assertSame(2, $fake->calls);
    }

    private function countingFakeGenerator(bool $fromAi = true): QuestionGenerator
    {
        return new class($fromAi) implements QuestionGenerator
        {
            public int $calls = 0;

            public function __construct(private bool $fromAi) {}

            public function generate(Topic $topic, Collection $materials, int $maxQuestions): array
            {
                $this->calls++;

                return [
                    'from_ai' => $this->fromAi,
                    'questions' => [[
                        'question' => 'Cached question '.$this->calls,
                        'options' => ['a', 'b', 'c', 'd'],
                        'correct_option' => 0,
                        'explanation' => 'because',
                    ]],
                ];
            }
        };
    }
}
