<?php

namespace App\Console\Commands;

use App\Domain\Flashcards\Actions\GenerateFlashcardsForMaterialAction;
use App\Domain\Flashcards\Models\FlashcardDeck;
use App\Domain\StudyLibrary\Enums\MaterialType;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use App\Domain\StudyLibrary\Models\Topic;
use Illuminate\Console\Command;

/**
 * GenerateFlashcardsForMaterialAction only ever runs once, at the moment a
 * material is published — a material published while Gemini's quota was
 * exhausted, before AI_PROVIDER=groq existed, or before the content format
 * changed from question/answer to a plain study point, got stuck with
 * whatever that older pass produced. This re-runs generation for every
 * topic's already-published materials against whichever generator is
 * bound right now, replacing the auto-generated deck's cards entirely
 * rather than appending to them.
 *
 * Safe to run against an already-published deck too: there's no SRS or
 * per-student progress tied to a card anymore (see FlashcardController),
 * so swapping a deck's cards never orphans anything — a student just sees
 * the refreshed set next time they open it.
 */
class RegenerateAutoFlashcardsCommand extends Command
{
    protected $signature = 'flashcards:regenerate-auto-decks {--topic=* : Limit to these topic IDs; defaults to every eligible topic}';

    protected $description = "Wipe and rebuild each topic's auto-generated flashcard deck from its currently-published materials";

    public function __construct(private GenerateFlashcardsForMaterialAction $generateFlashcards)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $topicIds = array_filter($this->option('topic'));
        $eligibleTypes = [MaterialType::Note, MaterialType::Tip, MaterialType::Slides];

        $topics = Topic::query()
            ->whereHas('studyMaterials', fn ($query) => $query->visibleToStudents()->whereIn('type', $eligibleTypes))
            ->when($topicIds, fn ($query) => $query->whereIn('id', $topicIds))
            ->get();

        $this->info("Found {$topics->count()} topic(s) with published, flashcard-eligible materials.");

        foreach ($topics as $topic) {
            $deck = FlashcardDeck::where('topic_id', $topic->id)->where('is_auto_generated', true)->first();

            $before = $deck?->flashcards()->count() ?? 0;
            $deck?->flashcards()->delete();

            $materials = StudyMaterial::query()
                ->where('topic_id', $topic->id)
                ->visibleToStudents()
                ->whereIn('type', $eligibleTypes)
                ->get();

            foreach ($materials as $material) {
                $this->generateFlashcards->handle($material);
            }

            $after = FlashcardDeck::where('topic_id', $topic->id)->where('is_auto_generated', true)->first()?->flashcards()->count() ?? 0;
            $this->line("  [{$topic->id}] {$topic->name} — {$before} -> {$after} cards");
        }

        return self::SUCCESS;
    }
}
