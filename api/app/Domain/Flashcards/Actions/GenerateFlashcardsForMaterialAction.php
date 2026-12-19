<?php

namespace App\Domain\Flashcards\Actions;

use App\Domain\Flashcards\Contracts\FlashcardGenerator;
use App\Domain\Flashcards\Models\Flashcard;
use App\Domain\Flashcards\Models\FlashcardDeck;
use App\Domain\Shared\Enums\ContentStatus;
use App\Domain\StudyLibrary\Enums\MaterialType;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use App\Support\Actions\Action;

/**
 * Triggered by PublishStudyMaterialAction the moment a material goes live
 * — never on create, so nothing gets generated from content an admin
 * might still edit or delete while it's still a draft. Cards land in one
 * shared, auto-generated deck per Topic (created on first use here, not a
 * new deck per material), and that deck stays in Draft status like any
 * other admin content — an admin still has to publish it before students
 * see it, same review step as everything else in this app.
 *
 * Video/Audio materials are skipped outright: they're just an external
 * link, with no text layer to extract and nothing here that can fetch and
 * read the actual linked content.
 */
class GenerateFlashcardsForMaterialAction extends Action
{
    private const MAX_CARDS_PER_MATERIAL = 10;

    public function __construct(private FlashcardGenerator $generator)
    {
    }

    public function handle(StudyMaterial $material): ?FlashcardDeck
    {
        if (! in_array($material->type, [MaterialType::Note, MaterialType::Tip, MaterialType::Slides], true)) {
            return null;
        }

        $cards = $this->generator->generate($material, self::MAX_CARDS_PER_MATERIAL);

        if (empty($cards)) {
            return null;
        }

        $deck = FlashcardDeck::firstOrCreate(
            ['topic_id' => $material->topic_id, 'is_auto_generated' => true],
            [
                'created_by' => $material->created_by,
                'title' => 'Auto-generated flashcards',
                'description' => "Flashcards generated automatically from this topic's study materials.",
                'status' => ContentStatus::Draft,
            ],
        );

        $nextOrder = $deck->flashcards()->max('order') + 1;

        foreach ($cards as $i => $card) {
            Flashcard::create([
                'deck_id' => $deck->id,
                'question' => $card['question'],
                'answer' => $card['answer'],
                'order' => $nextOrder + $i,
            ]);
        }

        return $deck;
    }
}
