<?php

namespace App\Domain\Flashcards\Generators;

use App\Domain\Flashcards\Contracts\FlashcardGenerator;
use App\Domain\StudyLibrary\Models\StudyMaterial;

/**
 * Fallback for GeminiFlashcardGenerator, same honesty principle as
 * AiPractice's TemplateQuestionGenerator: a simple fill-in-the-blank
 * card built from the material's own text, no external call, and no
 * pretending to be AI-written.
 *
 * Works for any material with usable text — Note/Tip's own body, or a
 * Slides PDF's text layer (extracted locally at upload time by
 * PdfTextExtractor, cached on extracted_text; see
 * StudyMaterialController). A scanned/image-only Slides PDF has neither,
 * so this returns nothing rather than manufacture a low-value "what
 * format is this file" card the way TemplateQuestionGenerator does for
 * video/audio — honest silence over filler.
 */
class TemplateFlashcardGenerator implements FlashcardGenerator
{
    public function generate(StudyMaterial $material, int $maxCards): array
    {
        $body = trim((string) $material->body);
        $text = $body !== '' ? $body : trim((string) $material->extracted_text);

        if ($text === '') {
            return [];
        }

        $sentences = collect(preg_split('/(?<=[.!?])\s+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->filter(fn ($s) => str_word_count($s) >= 6)
            ->values();

        return $sentences
            ->take($maxCards)
            ->map(fn ($sentence) => $this->buildCard($material, $sentence))
            ->filter()
            ->values()
            ->all();
    }

    private function buildCard(StudyMaterial $material, string $sentence): ?array
    {
        $words = preg_split('/\s+/', trim($sentence), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $candidateIndex = $this->longestWordIndex($words);

        if ($candidateIndex === null) {
            return null;
        }

        $blanked = $words;
        $blanked[$candidateIndex] = '_____';

        return [
            'question' => 'Fill in the blank (from "'.$material->title.'"): "'.implode(' ', $blanked).'"',
            'answer' => $sentence,
        ];
    }

    private function longestWordIndex(array $words): ?int
    {
        $bestIndex = null;
        $bestLength = 0;
        foreach ($words as $i => $word) {
            $clean = trim($word, ".,;:!?\"'()");
            if (strlen($clean) > $bestLength && strlen($clean) >= 4) {
                $bestLength = strlen($clean);
                $bestIndex = $i;
            }
        }

        return $bestIndex;
    }
}
