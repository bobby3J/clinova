<?php

namespace App\Domain\Flashcards\Generators;

use App\Domain\Flashcards\Contracts\FlashcardGenerator;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Same shape as AiPractice's GeminiQuestionGenerator — grounded strictly in
 * one material's own content (body text, or a Slides PDF's own text layer,
 * extracted locally at upload time by PdfTextExtractor and cached on
 * extracted_text — see StudyMaterialController), falling back to
 * TemplateFlashcardGenerator on any failure rather than breaking the
 * publish action that triggers this (see GenerateFlashcardsForMaterialAction).
 *
 * Sends plain extracted text, not the raw PDF inlined as base64 — a
 * text-only Gemini call reliably comes back in a few seconds, while an
 * inlined-PDF call is heavy enough server-side to be the first thing to
 * time out or 503 during a demand spike. Trades away reading diagrams/
 * charts directly for a call that's actually fast and reliable, which
 * matters more here since the template fallback also needs real extracted
 * text to produce anything for a Slides material.
 */
class GeminiFlashcardGenerator implements FlashcardGenerator
{
    public function __construct(private TemplateFlashcardGenerator $fallback)
    {
    }

    public function generate(StudyMaterial $material, int $maxCards): array
    {
        try {
            return $this->generateWithGemini($material, $maxCards);
        } catch (Throwable $e) {
            Log::warning('Gemini flashcard generation failed, falling back to template generator.', [
                'study_material_id' => $material->id,
                'error' => $e->getMessage(),
            ]);

            return $this->fallback->generate($material, $maxCards);
        }
    }

    private function generateWithGemini(StudyMaterial $material, int $maxCards): array
    {
        $key = config('services.gemini.key');
        $model = config('services.gemini.model');

        if (! $key) {
            throw new RuntimeException('GEMINI_API_KEY is not configured.');
        }

        $content = $this->resolveContent($material);

        if ($content === null) {
            throw new RuntimeException('Material has no extractable text (body or PDF text layer) to generate from.');
        }

        $parts = [
            ['text' => $this->buildPrompt($material, $maxCards, $content)],
        ];

        $response = Http::timeout(90)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}", [
                'contents' => [
                    ['parts' => $parts],
                ],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    // See GeminiQuestionGenerator's own comment on this —
                    // same truncation risk for a large card count.
                    'maxOutputTokens' => 32768,
                    'responseSchema' => [
                        'type' => 'ARRAY',
                        'items' => [
                            'type' => 'OBJECT',
                            'properties' => [
                                'question' => ['type' => 'STRING'],
                                'answer' => ['type' => 'STRING'],
                            ],
                            'required' => ['question', 'answer'],
                        ],
                    ],
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException("Gemini API request failed: HTTP {$response->status()} {$response->body()}");
        }

        $text = $response->json('candidates.0.content.parts.0.text');

        if (! $text) {
            throw new RuntimeException('Gemini API returned no content.');
        }

        $cards = $this->decodeCards($text);

        if (! is_array($cards)) {
            throw new RuntimeException('Gemini API returned unparsable flashcard data.');
        }

        $valid = collect($cards)->filter(fn ($c) => $this->isValidCard($c))->values();

        if ($valid->isEmpty()) {
            throw new RuntimeException('Gemini API returned no valid flashcards.');
        }

        return $valid
            ->take($maxCards)
            ->map(fn (array $c) => [
                'question' => $c['question'],
                'answer' => $c['answer'],
            ])
            ->all();
    }

    /** See GeminiQuestionGenerator::decodeQuestions — same recovery for a truncated array. */
    private function decodeCards(string $text): ?array
    {
        $cards = json_decode($text, true);

        if (is_array($cards)) {
            return $cards;
        }

        $lastComplete = strrpos($text, '}');

        if ($lastComplete === false) {
            return null;
        }

        $repaired = rtrim(substr($text, 0, $lastComplete + 1)).']';
        $cards = json_decode($repaired, true);

        return is_array($cards) ? $cards : null;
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
            or duplicating cards. Return only the flashcards as structured data, nothing else.
            PROMPT;
    }

    private function isValidCard(mixed $c): bool
    {
        return is_array($c) && ! empty($c['question']) && ! empty($c['answer']);
    }
}
