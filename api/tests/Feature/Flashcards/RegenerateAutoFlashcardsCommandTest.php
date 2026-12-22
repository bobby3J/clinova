<?php

namespace Tests\Feature\Flashcards;

use App\Domain\Flashcards\Actions\GenerateFlashcardsForMaterialAction;
use App\Domain\Flashcards\Models\FlashcardDeck;
use App\Domain\Shared\Enums\ContentStatus;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use App\Domain\StudyLibrary\Models\Topic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Same no-API-key precedent as AutoGenerateFlashcardsTest — Template fallback runs deterministically. */
class RegenerateAutoFlashcardsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_rebuilds_a_draft_decks_cards_from_scratch(): void
    {
        $topic = Topic::factory()->create();
        $material = StudyMaterial::factory()->published()->create([
            'topic_id' => $topic->id,
            'type' => 'note',
            'body' => 'The normal adult resting heart rate ranges from sixty to one hundred beats per minute.',
        ]);
        app(GenerateFlashcardsForMaterialAction::class)->handle($material);

        $deck = FlashcardDeck::where('topic_id', $topic->id)->where('is_auto_generated', true)->firstOrFail();
        $staleCardId = $deck->flashcards()->first()->id;

        $this->artisan('flashcards:regenerate-auto-decks')->assertSuccessful();

        $this->assertDatabaseMissing('flashcards', ['id' => $staleCardId]);
        $this->assertGreaterThan(0, $deck->fresh()->flashcards()->count());
    }

    public function test_it_generates_a_fresh_deck_for_a_topic_that_never_had_one(): void
    {
        $topic = Topic::factory()->create();
        StudyMaterial::factory()->published()->create([
            'topic_id' => $topic->id,
            'type' => 'note',
            'body' => 'The normal adult resting heart rate ranges from sixty to one hundred beats per minute.',
        ]);

        $this->assertDatabaseMissing('flashcard_decks', ['topic_id' => $topic->id]);

        $this->artisan('flashcards:regenerate-auto-decks')->assertSuccessful();

        $deck = FlashcardDeck::where('topic_id', $topic->id)->where('is_auto_generated', true)->first();
        $this->assertNotNull($deck);
        $this->assertGreaterThan(0, $deck->flashcards()->count());
    }

    /**
     * No SRS/per-student progress is tied to a card anymore — swapping an
     * already-published deck's cards is safe, so this rebuilds it like any
     * other deck rather than skipping it.
     */
    public function test_it_also_rebuilds_an_already_published_decks_cards(): void
    {
        $topic = Topic::factory()->create();
        $material = StudyMaterial::factory()->published()->create([
            'topic_id' => $topic->id,
            'type' => 'note',
            'body' => 'The normal adult resting heart rate ranges from sixty to one hundred beats per minute.',
        ]);
        app(GenerateFlashcardsForMaterialAction::class)->handle($material);

        $deck = FlashcardDeck::where('topic_id', $topic->id)->where('is_auto_generated', true)->firstOrFail();
        $deck->update(['status' => ContentStatus::Published]);
        $staleCardId = $deck->flashcards()->first()->id;

        $this->artisan('flashcards:regenerate-auto-decks')->assertSuccessful();

        $this->assertDatabaseMissing('flashcards', ['id' => $staleCardId]);
        $this->assertSame(ContentStatus::Published, $deck->fresh()->status);
        $this->assertGreaterThan(0, $deck->fresh()->flashcards()->count());
    }

    public function test_the_topic_option_limits_which_decks_are_touched(): void
    {
        $targetTopic = Topic::factory()->create();
        $otherTopic = Topic::factory()->create();

        foreach ([$targetTopic, $otherTopic] as $topic) {
            $material = StudyMaterial::factory()->published()->create([
                'topic_id' => $topic->id,
                'type' => 'note',
                'body' => 'The normal adult resting heart rate ranges from sixty to one hundred beats per minute.',
            ]);
            app(GenerateFlashcardsForMaterialAction::class)->handle($material);
        }

        $otherDeck = FlashcardDeck::where('topic_id', $otherTopic->id)->firstOrFail();
        $otherCardId = $otherDeck->flashcards()->first()->id;

        $this->artisan('flashcards:regenerate-auto-decks', ['--topic' => [$targetTopic->id]])->assertSuccessful();

        $this->assertDatabaseHas('flashcards', ['id' => $otherCardId]);
    }
}
