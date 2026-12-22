<?php

namespace Tests\Feature\Flashcards;

use App\Domain\Flashcards\Models\Flashcard;
use App\Domain\Flashcards\Models\FlashcardDeck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class FlashcardTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    public function test_students_can_list_cards_in_a_published_deck(): void
    {
        $deck = FlashcardDeck::factory()->published()->create();
        Flashcard::factory()->count(3)->create(['deck_id' => $deck->id]);

        $response = $this->actingAs($this->student())
            ->getJson("/api/flashcards/decks/{$deck->id}/cards");

        $response->assertOk();
        $this->assertCount(3, $response->json('data'));
    }

    /**
     * FlashcardController::index() authorizes against the parent deck's
     * 'view' ability — there's no Policy on Flashcard itself, a card's
     * visibility is entirely inherited from its deck's review status.
     */
    public function test_students_cannot_list_cards_in_a_draft_deck(): void
    {
        $deck = FlashcardDeck::factory()->create(); // draft
        Flashcard::factory()->create(['deck_id' => $deck->id]);

        $this->actingAs($this->student())
            ->getJson("/api/flashcards/decks/{$deck->id}/cards")
            ->assertForbidden();
    }

    public function test_students_cannot_add_a_card_to_a_deck(): void
    {
        $deck = FlashcardDeck::factory()->published()->create();

        $this->actingAs($this->student())
            ->postJson('/api/flashcards/cards', [
                'deck_id' => $deck->id,
                'content' => 'Hacked study point.',
            ])
            ->assertForbidden();
    }

    /**
     * A FormRequest's authorize() runs BEFORE its rules() — so a
     * nonexistent deck_id hits StoreFlashcardRequest's null-guard
     * (`$deck !== null && ...`) first, not the exists:flashcard_decks,id
     * validation rule. This proves that guard actually resolves to a
     * clean 403, not a TypeError from handing null to the Policy — the
     * exact edge case that motivated writing it in the first place.
     */
    public function test_creating_a_card_with_an_invalid_deck_id_is_rejected_not_a_server_error(): void
    {
        $this->actingAs($this->admin())
            ->postJson('/api/flashcards/cards', [
                'deck_id' => 999999,
                'content' => 'Orphan study point.',
            ])
            ->assertForbidden();
    }

    public function test_admin_can_add_a_card_to_a_deck(): void
    {
        $deck = FlashcardDeck::factory()->create();

        $response = $this->actingAs($this->admin())
            ->postJson('/api/flashcards/cards', [
                'deck_id' => $deck->id,
                'content' => 'Normal adult resting heart rate ranges from 60-100 beats per minute.',
                'order' => 1,
            ]);

        $response->assertCreated();
        $this->assertDatabaseHas('flashcards', [
            'deck_id' => $deck->id,
            'content' => 'Normal adult resting heart rate ranges from 60-100 beats per minute.',
        ]);
    }

    /**
     * Regression test for the same bug as TopicTest's equivalent — see
     * that test's docblock. Caught here first via manual curl
     * verification while wiring the frontend, which is what prompted the
     * audit that found Topic had it too.
     */
    public function test_creating_a_card_without_an_order_defaults_to_zero(): void
    {
        $deck = FlashcardDeck::factory()->create();

        $response = $this->actingAs($this->admin())
            ->postJson('/api/flashcards/cards', [
                'deck_id' => $deck->id,
                'content' => 'No explicit order should default to 0.',
            ]);

        $response->assertCreated();
        $response->assertJsonPath('data.order', 0);
    }

    public function test_admin_can_update_a_card(): void
    {
        $card = Flashcard::factory()->create(['content' => 'Old study point.']);

        $this->actingAs($this->admin())
            ->patchJson("/api/flashcards/cards/{$card->id}", ['content' => 'New study point.'])
            ->assertOk();

        $this->assertDatabaseHas('flashcards', ['id' => $card->id, 'content' => 'New study point.']);
    }

    public function test_students_cannot_update_a_card(): void
    {
        $card = Flashcard::factory()->create(['content' => 'Old study point.']);

        $this->actingAs($this->student())
            ->patchJson("/api/flashcards/cards/{$card->id}", ['content' => 'Hacked study point.'])
            ->assertForbidden();

        $this->assertDatabaseHas('flashcards', ['id' => $card->id, 'content' => 'Old study point.']);
    }

    public function test_admin_can_delete_a_card(): void
    {
        $card = Flashcard::factory()->create();

        $this->actingAs($this->admin())
            ->deleteJson("/api/flashcards/cards/{$card->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('flashcards', ['id' => $card->id]);
    }

    public function test_students_cannot_delete_a_card(): void
    {
        $card = Flashcard::factory()->create();

        $this->actingAs($this->student())
            ->deleteJson("/api/flashcards/cards/{$card->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('flashcards', ['id' => $card->id]);
    }

    /**
     * See StudyLibrary\SubjectTest's equivalent — same reasoning. The
     * description truncates the content (Str::limit, 50 chars) since a
     * card has no title field to log instead.
     */
    public function test_deleting_a_card_creates_an_activity_log_entry(): void
    {
        $admin = $this->admin();
        $card = Flashcard::factory()->create(['content' => 'Normal fetal heart rate ranges from 110-160 bpm.']);

        $this->actingAs($admin)
            ->deleteJson("/api/flashcards/cards/{$card->id}")
            ->assertNoContent();

        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_id' => $admin->id,
            'action' => 'deleted_flashcard',
            'subject_type' => (new Flashcard)->getMorphClass(),
            'subject_id' => $card->id,
            'description' => 'Deleted flashcard "Normal fetal heart rate ranges from 110-160 bpm."',
        ]);
    }
}
