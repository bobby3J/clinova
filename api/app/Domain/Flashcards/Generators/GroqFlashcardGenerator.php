<?php

namespace App\Domain\Flashcards\Generators;

use App\Domain\Flashcards\Contracts\FlashcardGenerator;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * See AiPractice's GroqQuestionGenerator for why this exists alongside
 * GeminiFlashcardGenerator — same contract, same content source (a
 * material's own body text or PdfTextExtractor's cached extracted_text,
 * never the raw file), falling back to TemplateFlashcardGenerator on any
 * failure.
 */
class GroqFlashcardGenerator implements FlashcardGenerator
{
    public function __construct(private TemplateFlashcardGenerator $fallback)
    {
    }

    public function generate(StudyMaterial $material, int $maxCards): array
    {
        try {
            return $this->generateWithGroq($material, $maxCards);
        } catch (Throwable $e) {
            Log::warning('Groq flashcard generation failed, falling back to template generator.', [
                'study_material_id' => $material->id,
                'error' => $e->getMessage(),
            ]);

            return $this->fallback->generate($material, $maxCards);
        }
    }

    private function generateWithGroq(StudyMaterial $material, int $maxCards): array
    {
        $key = config('services.groq.key');
        $model = config('services.groq.model');

        if (! $key) {
            throw new RuntimeException('GROQ_API_KEY is not configured.');
        }

        $content = $this->resolveContent($material);

        if ($content === null) {
            throw new RuntimeException('Material has no extractable text (body or PDF text layer) to generate from.');
        }

        $response = Http::timeout(90)
            ->withToken($key)
            ->post('https://api.groq.com/openai/v1/chat/completions', [
                'model' => $model,
                'messages' => [
                    ['role' => 'user', 'content' => $this->buildPrompt($material, $maxCards, $content)],
                ],
                'response_format' => ['type' => 'json_object'],
                'max_completion_tokens' => 32768,
            ]);

        if ($response->failed()) {
            throw new RuntimeException("Groq API request failed: HTTP {$response->status()} {$response->body()}");
        }

        $text = $response->json('choices.0.message.content');

        if (! $text) {
            throw new RuntimeException('Groq API returned no content.');
        }

        $cards = $this->decodeCards($text);

        if (! is_array($cards)) {
            throw new RuntimeException('Groq API returned unparsable flashcard data.');
        }

        $valid = collect($cards)->filter(fn ($c) => $this->isValidCard($c))->values();

        if ($valid->isEmpty()) {
            throw new RuntimeException('Groq API returned no valid flashcards.');
        }

        return $valid
            ->take($maxCards)
            ->map(fn (array $c) => [
                'question' => $c['question'],
                'answer' => $c['answer'],
            ])
            ->all();
    }

    /** See GroqQuestionGenerator::decodeQuestions — same object-wrapper recovery for a truncated array. */
    private function decodeCards(string $text): ?array
    {
        $text = trim($text);
        $text = preg_replace('/^```(?:json)?|```$/m', '', $text) ?? $text;

        $decoded = json_decode($text, true);

        if (is_array($decoded) && is_array($decoded['cards'] ?? null)) {
            return $decoded['cards'];
        }

        $lastComplete = strrpos($text, '}');

        if ($lastComplete === false) {
            return null;
        }

        $repaired = rtrim(substr($text, 0, $lastComplete + 1)).']}';
        $decoded = json_decode($repaired, true);

        return is_array($decoded) && is_array($decoded['cards'] ?? null) ? $decoded['cards'] : null;
    }

    private function resolveContent(StudyMaterial $material): ?string
    {
        $body = trim((string) $material->body);
        if ($body !== '') {
            return $body;
        }

        $extracted = trim((string) $material->extracted_text);

        return $extracted !== '' ? $extracted : null;
    }

    private function buildPrompt(StudyMaterial $material, int $maxCards, string $content): string
    {
        return <<<PROMPT
            You are writing flashcards for nursing and midwifery students, based strictly on
            the study material below, titled "{$material->title}".

            Study material:
            {$content}

            Generate up to {$maxCards} flashcards, thoroughly covering the material — ask about
            multiple distinct facts, definitions, or steps rather than one card per material.
            Each flashcard must:
            - Have a clear, specific question on the front ("question").
            - Have a concise, correct answer on the back ("answer"), answerable directly from
              the material above — do not invent facts not present in it.
            - Be distinct from every other flashcard — never repeat the same fact or near-duplicate wording.
            - Only be drawn from real subject-matter content. A slide deck's text can include a
              cover or contact slide (lecturer name, qualifications, email, phone number, course
              code, page numbers, dates) — ignore all of that entirely and never write a card
              about it, even if it's the only content on a slide.
            - Test genuine understanding (application, reasoning, comparison, clinical relevance) —
              never a bare sentence-completion blank that just echoes the material's own wording
              back with one word missing.

            If the material does not contain enough distinct, grounded facts to support
            {$maxCards} non-repetitive flashcards, return fewer rather than inventing information
            or duplicating cards.

            Respond with a single JSON object of the exact shape
            {"cards": [{"question": "...", "answer": "..."}]}
            and nothing else — no markdown, no commentary outside that object.
            PROMPT;
    }

    private function isValidCard(mixed $c): bool
    {
        return is_array($c) && ! empty($c['question']) && ! empty($c['answer']);
    }
}
