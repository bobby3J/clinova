<?php

namespace App\Console\Commands;

use App\Domain\Flashcards\Actions\GenerateFlashcardsForMaterialAction;
use App\Domain\Flashcards\Models\FlashcardDeck;
use App\Domain\Shared\Enums\ContentStatus;
use App\Domain\StudyLibrary\Enums\MaterialType;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use App\Domain\StudyLibrary\Models\Topic;
use Illuminate\Console\Command;

/**
 * GenerateFlashcardsForMaterialAction only ever runs once, at the moment a
 * material is published — a material published while Gemini's quota was
 * exhausted, or before AI_PROVIDER=groq existed, got stuck with whatever
 * TemplateFlashcardGenerator produced (or, for a material published before
 * flashcard auto-generation existed at all, nothing). This re-runs
 * generation for every topic's already-published materials against
 * whichever generator is bound right now, replacing the auto-generated
 * deck's cards entirely rather than appending to them.
 *
 * Safe to run any time an admin hasn't published that specific
 * auto-generated deck yet — see FlashcardProgressController::index(), which
 * only ever surfaces cards from a *published* deck, so wiping an unpublished
 * deck's cards can't orphan a student's review progress. Confirm that before
 * running this against a deck that's actually live.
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

            if ($deck && $deck->status === ContentStatus::Published) {
                $this->warn("  [{$topic->id}] {$topic->name} — deck is already published, skipped (would orphan student progress).");

                continue;
            }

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
