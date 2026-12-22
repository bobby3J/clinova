<?php

namespace App\Domain\AiPractice\Generators;

use App\Domain\AiPractice\Contracts\QuestionGenerator;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use App\Domain\StudyLibrary\Models\Topic;
use Illuminate\Support\Collection;

/**
 * GeminiQuestionGenerator's fallback for whenever that real API call fails
 * — genuinely functional, not a fake/broken placeholder, but deliberately
 * **not** AI: a simple fill-in-the-blank generator built from a material's
 * own text, with no external API call at all. The explanation text it
 * produces doesn't call this out to the student (that distinction matters
 * for logs and code, not for someone mid-quiz), so don't reintroduce a
 * "not AI"-style disclaimer here without checking that's actually wanted
 * again.
 *
 * One question per *qualifying sentence*, not one per material — a single
 * material with enough body text can alone produce dozens of questions.
 * Still honest: it never invents content or repeats the same blank twice,
 * so a short material legitimately yields fewer questions than
 * $maxQuestions, rather than padding the count with duplicates.
 *
 * Swap point for later: bind a new class (e.g. AnthropicQuestionGenerator)
 * to QuestionGenerator::class instead of this one — GeneratePracticeSetAction
 * and everything downstream of it doesn't change at all.
 */
class TemplateQuestionGenerator implements QuestionGenerator
{
    public function generate(Topic $topic, Collection $materials, int $maxQuestions): array
    {
        $questions = collect();

        foreach ($materials as $material) {
            if ($questions->count() >= $maxQuestions) {
                break;
            }

            $remaining = $maxQuestions - $questions->count();
            $questions = $questions->merge($this->buildQuestionsForMaterial($material, $remaining));
        }

        return ['from_ai' => false, 'questions' => $questions->take($maxQuestions)->values()->all()];
    }

    /** @return Collection<int, array> */
    private function buildQuestionsForMaterial(StudyMaterial $material, int $limit): Collection
    {
        $body = trim((string) $material->body);
        $text = $body !== '' ? $body : trim((string) $material->extracted_text);

        if ($text === '') {
            return collect([$this->buildTypeQuestion($material)]);
        }

        $sentences = $this->splitIntoUnits($text);

        if ($sentences->isEmpty()) {
            return collect([$this->buildTypeQuestion($material)]);
        }

        $fullWordPool = collect(preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->map(fn ($w) => trim($w, ".,;:!?\"'()"))
            ->filter(fn ($w) => strlen($w) >= 4)
            ->reject(fn ($w) => $this->looksLikeContactInfo($w));

        return $sentences
            ->take($limit)
            ->map(fn ($sentence) => $this->buildBlankQuestion($material, $sentence, $fullWordPool))
            ->filter()
            ->values();
    }

    private function buildBlankQuestion(StudyMaterial $material, string $sentence, Collection $fullWordPool): ?array
    {
        $words = preg_split('/\s+/', trim($sentence), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $candidateIndex = $this->longestWordIndex($words);

        if ($candidateIndex === null) {
            return null;
        }

        $answerWord = trim($words[$candidateIndex], ".,;:!?\"'()");
        $blanked = $words;
        $blanked[$candidateIndex] = '_____';

        $distractors = $fullWordPool
            ->filter(fn ($w) => strcasecmp($w, $answerWord) !== 0)
            ->unique()
            ->shuffle()
            ->take(3)
            ->values();

        $fillers = ['process', 'pattern', 'response', 'balance', 'system'];
        while ($distractors->count() < 3) {
            $distractors->push(array_shift($fillers) ?? 'option');
        }

        $options = $distractors->push($answerWord)->shuffle()->values();

        return [
            'question' => 'Fill in the blank (from "'.$material->title.'"): "'.implode(' ', $blanked).'"',
            'options' => $options->all(),
            'correct_option' => $options->search($answerWord),
            'explanation' => 'The full sentence reads: "'.$sentence.'"',
        ];
    }

    /** video/audio materials, or any note/tip/slides with no usable text. */
    private function buildTypeQuestion(StudyMaterial $material): array
    {
        $typeLabels = ['note' => 'Note', 'video' => 'Video', 'audio' => 'Audio', 'tip' => 'Exam Tip', 'slides' => 'Slide Deck'];
        $correctLabel = $typeLabels[$material->type->value] ?? ucfirst($material->type->value);
        $options = collect($typeLabels)->values()->shuffle();

        return [
            'question' => 'What type of resource is "'.$material->title.'"?',
            'options' => $options->all(),
            'correct_option' => $options->search($correctLabel),
            'explanation' => '"'.$material->title.'" is a '.$correctLabel.' resource.',
        ];
    }

    /**
     * Splits on line breaks first, then on sentence punctuation within each
     * line — a slide bullet ("Four stages of labour") has no terminal
     * punctuation at all, so treating the whole text as one punctuation-
     * delimited stream (the old approach) either merged a deck's bullets
     * into one run-on line or lost them if PdfTextExtractor had already
     * collapsed the line breaks. A 4-token floor (down from a 6-word
     * str_word_count() floor) keeps most real bullets usable while still
     * skipping bare headers/page numbers — counted the same way
     * buildBlankQuestion tokenizes the line (split on whitespace), not via
     * str_word_count(), which disagreed on anything with embedded symbols
     * (e.g. "Glcα1-4Glc" reads as multiple "words" to str_word_count() but
     * is one single whitespace-delimited token) and could let through a
     * line with only one real token to blank, producing a question that
     * was just "_____" with nothing else.
     *
     * Also drops any line containing an email address, URL, or phone
     * number — slide decks routinely have a title/contact slide ("Dr. X,
     * email: name@example.com"), and blanking out the longest word on a
     * line like that asks the student to recall someone's email address,
     * not anything they were actually taught.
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
     * A title/cover slide's author credit ("Caleb Kesse Firempong (PhD)")
     * reads as a perfectly good 4-token line to the generic floor check
     * above, but blanking it just asks the student to recall the
     * lecturer's name — nothing they were taught. Only matches a line that
     * is *entirely* a short run of Title-Case name words followed by a
     * parenthetical credential, so an ordinary sentence that happens to
     * mention a credential in passing ("assisted by a Registered Nurse
     * (RN) on duty") isn't caught by this.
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
