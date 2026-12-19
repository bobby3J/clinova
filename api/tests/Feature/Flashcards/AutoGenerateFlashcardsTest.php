<?php

namespace Tests\Feature\Flashcards;

use App\Domain\Flashcards\Models\FlashcardDeck;
use App\Domain\Shared\Enums\ContentStatus;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use App\Domain\StudyLibrary\Models\Topic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * No Gemini API key in the test env, so GeminiFlashcardGenerator always
 * throws and falls back to TemplateFlashcardGenerator — same precedent as
 * GeneratePracticeSetTest, no fake binding needed to exercise the real
 * publish -> generate flow end to end.
 */
class AutoGenerateFlashcardsTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    public function test_publishing_a_note_creates_a_draft_auto_generated_deck(): void
    {
        $topic = Topic::factory()->create();
        $material = StudyMaterial::factory()->create([
            'topic_id' => $topic->id,
            'type' => 'note',
            'body' => 'The normal adult resting heart rate ranges from sixty to one hundred beats per minute.',
        ]);

        $this->actingAs($this->admin())
            ->postJson("/api/study-library/materials/{$material->id}/publish")
            ->assertOk();

        $this->assertDatabaseHas('flashcard_decks', [
            'topic_id' => $topic->id,
            'is_auto_generated' => true,
            'status' => ContentStatus::Draft->value,
        ]);

        $deck = FlashcardDeck::where('topic_id', $topic->id)->where('is_auto_generated', true)->firstOrFail();
        $this->assertGreaterThan(0, $deck->flashcards()->count());
    }

    public function test_publishing_a_video_material_does_not_generate_flashcards(): void
    {
        $topic = Topic::factory()->create();
        $material = StudyMaterial::factory()->create([
            'topic_id' => $topic->id,
            'type' => 'video',
            'body' => null,
            'url' => 'https://example.com/video.mp4',
        ]);

        $this->actingAs($this->admin())
            ->postJson("/api/study-library/materials/{$material->id}/publish")
            ->assertOk();

        $this->assertDatabaseMissing('flashcard_decks', ['topic_id' => $topic->id]);
    }

    public function test_publishing_two_materials_in_the_same_topic_share_one_auto_generated_deck(): void
    {
        $topic = Topic::factory()->create();
        $first = StudyMaterial::factory()->create([
            'topic_id' => $topic->id,
            'type' => 'note',
            'body' => 'The normal adult resting heart rate ranges from sixty to one hundred beats per minute.',
        ]);
        $second = StudyMaterial::factory()->create([
            'topic_id' => $topic->id,
            'type' => 'tip',
            'body' => 'Always confirm patient identity before administering any medication.',
        ]);

        $admin = $this->admin();
        $this->actingAs($admin)->postJson("/api/study-library/materials/{$first->id}/publish")->assertOk();
        $this->actingAs($admin)->postJson("/api/study-library/materials/{$second->id}/publish")->assertOk();

        $this->assertDatabaseCount('flashcard_decks', 1);
        $deck = FlashcardDeck::where('topic_id', $topic->id)->where('is_auto_generated', true)->firstOrFail();
        $this->assertGreaterThan(1, $deck->flashcards()->count());
    }

    /**
     * extracted_text is populated at upload time by PdfTextExtractor (see
     * StudyMaterialController) — this confirms the generation pipeline
     * actually reads it for a Slides material with no body, the same way
     * it reads body for Note/Tip.
     */
    public function test_publishing_a_slides_material_with_extracted_text_creates_flashcards(): void
    {
        $topic = Topic::factory()->create();
        $material = StudyMaterial::factory()->slides()->create([
            'topic_id' => $topic->id,
            'extracted_text' => 'The normal adult resting heart rate ranges from sixty to one hundred beats per minute.',
        ]);

        $this->actingAs($this->admin())
            ->postJson("/api/study-library/materials/{$material->id}/publish")
            ->assertOk();

        $deck = FlashcardDeck::where('topic_id', $topic->id)->where('is_auto_generated', true)->first();
        $this->assertNotNull($deck);
        $this->assertGreaterThan(0, $deck->flashcards()->count());
    }

    public function test_publishing_a_slides_material_with_no_extracted_text_generates_nothing(): void
    {
        $topic = Topic::factory()->create();
        $material = StudyMaterial::factory()->slides()->create(['topic_id' => $topic->id]);

        $this->actingAs($this->admin())
            ->postJson("/api/study-library/materials/{$material->id}/publish")
            ->assertOk();

        $this->assertDatabaseMissing('flashcard_decks', ['topic_id' => $topic->id]);
    }

    public function test_manually_created_decks_are_not_flagged_as_auto_generated(): void
    {
        $deck = FlashcardDeck::factory()->create();

        $this->assertFalse($deck->fresh()->is_auto_generated);
    }

    public function test_only_admins_see_the_is_auto_generated_flag(): void
    {
        $topic = Topic::factory()->create();
        $deck = FlashcardDeck::factory()->published()->create([
            'topic_id' => $topic->id,
            'is_auto_generated' => true,
        ]);

        $adminResponse = $this->actingAs($this->admin())->getJson('/api/flashcards/decks');
        $adminDeck = collect($adminResponse->json('data'))->firstWhere('id', $deck->id);
        $this->assertTrue($adminDeck['is_auto_generated']);

        $studentResponse = $this->actingAs($this->student())->getJson('/api/flashcards/decks');
        $studentDeck = collect($studentResponse->json('data'))->firstWhere('id', $deck->id);
        $this->assertArrayNotHasKey('is_auto_generated', $studentDeck);
    }
}
