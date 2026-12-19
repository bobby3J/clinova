<?php

namespace App\Domain\Flashcards\Contracts;

use App\Domain\StudyLibrary\Models\StudyMaterial;

/**
 * Same swap-point shape as AiPractice's QuestionGenerator — bind a
 * different implementation in AppServiceProvider, nothing downstream
 * changes. Scoped to a single StudyMaterial, not a whole Topic's worth:
 * this generates "the flashcards this one upload is worth," triggered at
 * the moment that one material is published (see
 * GenerateFlashcardsForMaterialAction), not an on-demand study-session
 * generator like AiPractice's.
 */
interface FlashcardGenerator
{
    /**
     * @return array<int, array{question: string, answer: string}>
     */
    public function generate(StudyMaterial $material, int $maxCards): array;
}
