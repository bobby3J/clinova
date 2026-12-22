<?php

namespace App\Domain\AiPractice\Generators;

use App\Domain\AiPractice\Contracts\QuestionGenerator;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use App\Domain\StudyLibrary\Models\Topic;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * The real AI-backed generator — calls Google's free-tier Gemini API,
 * grounded strictly in the topic's own published material text (never a
 * bare topic name) per this domain's content-source decision. A Slides
 * material contributes its PDF's own text layer — extracted locally at
 * upload time by PdfTextExtractor and cached on extracted_text, see
 * StudyMaterialController — sent as plain text alongside everything else,
 * not the raw PDF inlined as base64: a text-only call reliably comes back
 * in a few seconds, while an inlined-PDF call is heavy enough server-side
 * to be the first thing to time out or 503 during a demand spike.
 *
 * Any failure (missing key, network error, rate limit, unparsable output)
 * falls back to TemplateQuestionGenerator rather than breaking the feature
 * outright — a real API call has real failure modes a free local generator
 * doesn't, and this is student-facing. That fallback no longer marks its
 * own output as non-AI in the explanation text shown to students — kept
 * that distinction in logs/comments instead of in front of them.
 */
class GeminiQuestionGenerator implements QuestionGenerator
{
    public function __construct(private TemplateQuestionGenerator $fallback) {}

    public function generate(Topic $topic, Collection $materials, int $maxQuestions): array
    {
        try {
            return ['from_ai' => true, 'questions' => $this->generateWithGemini($topic, $materials, $maxQuestions)];
        } catch (Throwable $e) {
            Log::warning('Gemini question generation failed, falling back to template generator.', [
                'topic_id' => $topic->id,
                'error' => $e->getMessage(),
            ]);

            return $this->fallback->generate($topic, $materials, $maxQuestions);
        }
    }

    private function generateWithGemini(Topic $topic, Collection $materials, int $maxQuestions): array
    {
        $key = config('services.gemini.key');
        $model = config('services.gemini.model');

        if (! $key) {
            throw new RuntimeException('GEMINI_API_KEY is not configured.');
        }

        $parts = [
            ['text' => $this->buildPrompt($topic, $materials, $maxQuestions)],
        ];

        $response = Http::timeout(90)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}", [
                'contents' => [
                    ['parts' => $parts],
                ],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    // 50 questions with 4 options + an explanation each can
                    // run well past 8192 tokens of JSON; too low a cap here
                    // silently truncates the array mid-object, which used
                    // to throw the whole response away (see decodeQuestions).
                    'maxOutputTokens' => 32768,
                    'responseSchema' => [
                        'type' => 'ARRAY',
                        'items' => [
                            'type' => 'OBJECT',
                            'properties' => [
                                'question' => ['type' => 'STRING'],
                                'options' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                                'correct_option' => ['type' => 'INTEGER'],
                                'explanation' => ['type' => 'STRING'],
                            ],
                            'required' => ['question', 'options', 'correct_option', 'explanation'],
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

        $questions = $this->decodeQuestions($text);

        if (! is_array($questions)) {
            throw new RuntimeException('Gemini API returned unparsable question data.');
        }

        $valid = collect($questions)->filter(fn ($q) => $this->isValidQuestion($q))->values();

        if ($valid->isEmpty()) {
            throw new RuntimeException('Gemini API returned no valid questions.');
        }

        return $valid
            ->take($maxQuestions)
            ->map(fn (array $q) => [
                'question' => $q['question'],
                'options' => array_values($q['options']),
                'correct_option' => (int) $q['correct_option'],
                'explanation' => $q['explanation'],
            ])
            ->all();
    }

    /**
     * Gemini's own `maxOutputTokens` cap can still cut the array off
     * mid-object for a large question count even after raising it — rather
     * than discard a response that's 90% complete, recover every complete
     * `{...}` object before the cut and decode just those.
     */
    private function decodeQuestions(string $text): ?array
    {
        $questions = json_decode($text, true);

        if (is_array($questions)) {
            return $questions;
        }

        $lastComplete = strrpos($text, '}');

        if ($lastComplete === false) {
            return null;
        }

        $repaired = rtrim(substr($text, 0, $lastComplete + 1)).']';
        $questions = json_decode($repaired, true);

        return is_array($questions) ? $questions : null;
    }

    private function buildPrompt(Topic $topic, Collection $materials, int $maxQuestions): string
    {
        $content = $materials
            ->map(fn (StudyMaterial $material) => "## {$material->title}\n".strip_tags($this->materialText($material)))
            ->implode("\n\n");

        return <<<PROMPT
            You are writing multiple-choice practice questions for nursing and midwifery
            students, based strictly on the study material below for the topic "{$topic->name}".

            Study material:
            {$content}

            Generate up to {$maxQuestions} multiple-choice questions, thoroughly covering the
            material — ask multiple distinct questions about different facts, details, or
            paragraphs within the same material where it supports that, rather than one question
            per material. Each question must:
            - Be answerable directly from the material above — do not invent facts not present in it.
            - Be distinct from every other question — never repeat the same fact or near-duplicate wording.
            - Have exactly 4 options, plausible and mutually exclusive.
            - Have exactly one correct option, given as a 0-based index into the options array.
            - Include a clear, moderately detailed explanation (3-5 sentences) of why that option is
              correct — don't just restate it, actually teach the underlying concept the way a
              lecturer would, grounded in and referencing the material directly.
            - Only be drawn from real subject-matter content. A slide deck's text can include a
              cover or contact slide (lecturer name, qualifications, email, phone number, course
              code, page numbers, dates) — ignore all of that entirely and never write a question
              about it, even if it's the only content on a slide.
            - Test genuine understanding (application, reasoning, comparison, clinical relevance) —
              never a bare sentence-completion blank that just echoes the material's own wording
              back with one word missing.

            If the material does not contain enough distinct, grounded facts to support
            {$maxQuestions} non-repetitive questions, return fewer rather than inventing
            information or duplicating questions. Return only the questions as structured data,
            nothing else.
            PROMPT;
    }

    private function materialText(StudyMaterial $material): string
    {
        $body = trim((string) $material->body);

        return $body !== '' ? $body : trim((string) $material->extracted_text);
    }

    private function isValidQuestion(mixed $q): bool
    {
        return is_array($q)
            && ! empty($q['question'])
            && is_array($q['options'] ?? null)
            && count($q['options']) === 4
            && isset($q['correct_option'])
            && is_numeric($q['correct_option'])
            && (int) $q['correct_option'] >= 0
            && (int) $q['correct_option'] <= 3
            && ! empty($q['explanation']);
    }
}
