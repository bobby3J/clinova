<?php

namespace App\Domain\Flashcards\Generators;

use App\Domain\Flashcards\Contracts\FlashcardGenerator;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use Illuminate\Support\Collection;

/**
 * Fallback for GeminiFlashcardGenerator/GroqFlashcardGenerator, same
 * honesty principle as AiPractice's TemplateQuestionGenerator: a card is
 * just one qualifying sentence from the material's own text, no external
 * call, and no pretending to be AI-written.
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

        return $this->splitIntoUnits($text)
            ->take($maxCards)
            ->map(fn ($sentence) => ['content' => $sentence])
            ->values()
            ->all();
    }

    /**
     * Splits on line breaks first, then sentence punctuation within each
     * line — see TemplateQuestionGenerator::splitIntoUnits for why slide
     * bullets need this instead of a single punctuation-delimited split,
     * why the floor is a whitespace-token count rather than
     * str_word_count(), and why a line with an email/URL/phone number is
     * rejected outright.
     *
     * @return Collection<int, string>
     */
    private function splitIntoUnits(string $text): Collection
    {
        return collect(preg_split('/\r\n|\r|\n/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->flatMap(fn ($line) => preg_split('/(?<=[.!?])\s+/', trim($line), -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->map(fn ($unit) => trim($unit))
            ->filter(fn ($unit) => count(preg_split('/\s+/', $unit, -1, PREG_SPLIT_NO_EMPTY) ?: []) >= 4)
            ->reject(fn ($unit) => $this->looksLikeContactInfo($unit) || $this->looksLikeAuthorCredit($unit))
            ->values();
    }

    private function looksLikeContactInfo(string $text): bool
    {
        return (bool) preg_match('/[^\s@]+@[^\s@]+\.[a-z]{2,}/i', $text)
            || (bool) preg_match('#https?://|www\.#i', $text)
            || (bool) preg_match('/(?:\+?\d[\s().-]*){7,}/', $text);
    }

    /**
     * See TemplateQuestionGenerator::looksLikeAuthorCredit — same reasoning,
     * duplicated per this codebase's established pattern for the two
     * Template generators.
     */
    private function looksLikeAuthorCredit(string $text): bool
    {
        $credentials = 'PhD|MD|MBChB|MBBS|MSc|BSc|MPH|RN|RM|RGN|MSN|BSN|DNP|Prof\.?|Dr\.?|BPharm|PharmD';

        if (! preg_match('/^(?<name>.+?)\s*\((?:'.$credentials.')\.?\)\.?$/i', trim($text), $matches)) {
            return false;
        }

        $nameWords = preg_split('/\s+/', trim($matches['name']), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return count($nameWords) >= 1
            && count($nameWords) <= 4
            && collect($nameWords)->every(fn ($word) => (bool) preg_match('/^[A-Z][a-z.\'-]*$/', $word));
    }
}
