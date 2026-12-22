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
 * Alternative real AI-backed generator to GeminiQuestionGenerator, same
 * contract and same "plain extracted text, never the raw file" content
 * source — see that class's docblock for why a text-only call is what this
 * app sends. Exists because Gemini's free tier is a shared *daily* quota
 * that this app's own traffic alone can exhaust; Groq's free tier runs on
 * the same per-request pricing model but with a materially higher daily
 * ceiling as of when this was written. Swap which one is bound to
 * QuestionGenerator::class in AppServiceProvider to switch.
 *
 * Any failure falls back to TemplateQuestionGenerator, identically to
 * GeminiQuestionGenerator.
 */
class GroqQuestionGenerator implements QuestionGenerator
{
    public function __construct(private TemplateQuestionGenerator $fallback) {}

    public function generate(Topic $topic, Collection $materials, int $maxQuestions): array
    {
        try {
            return ['from_ai' => true, 'questions' => $this->generateWithGroq($topic, $materials, $maxQuestions)];
        } catch (Throwable $e) {
            Log::warning('Groq question generation failed, falling back to template generator.', [
                'topic_id' => $topic->id,
                'error' => $e->getMessage(),
            ]);

            return $this->fallback->generate($topic, $materials, $maxQuestions);
        }
    }

    private function generateWithGroq(Topic $topic, Collection $materials, int $maxQuestions): array
    {
        $key = config('services.groq.key');
        $model = config('services.groq.model');

        if (! $key) {
            throw new RuntimeException('GROQ_API_KEY is not configured.');
        }

        $response = Http::timeout(90)
            ->withToken($key)
            ->post('https://api.groq.com/openai/v1/chat/completions', [
                'model' => $model,
                'messages' => [
                    ['role' => 'user', 'content' => $this->buildPrompt($topic, $materials, $maxQuestions)],
                ],
                'response_format' => ['type' => 'json_object'],
                // Same reasoning as Gemini's maxOutputTokens: 50 questions'
                // worth of options + explanations can run long, and a cap
                // that's too low silently truncates mid-object.
                'max_completion_tokens' => 32768,
            ]);

        if ($response->failed()) {
            throw new RuntimeException("Groq API request failed: HTTP {$response->status()} {$response->body()}");
        }

        $text = $response->json('choices.0.message.content');

        if (! $text) {
            throw new RuntimeException('Groq API returned no content.');
        }

        $questions = $this->decodeQuestions($text);

        if (! is_array($questions)) {
            throw new RuntimeException('Groq API returned unparsable question data.');
        }

        $valid = collect($questions)->filter(fn ($q) => $this->isValidQuestion($q))->values();

        if ($valid->isEmpty()) {
            throw new RuntimeException('Groq API returned no valid questions.');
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
     * Groq's JSON mode only guarantees *valid JSON*, not our schema, and
     * (like Gemini) a large question count can still get cut off mid-object
     * at the token cap — recover every complete question object before the
     * cut rather than discard an otherwise-good response. The root object
     * is `{"questions": [...]}`, not a bare array (Groq/OpenAI-style JSON
     * mode requires an object at the top level), so the brace-matching has
     * one more level to close than Gemini's does.
     */
    private function decodeQuestions(string $text): ?array
    {
        $text = trim($text);
        $text = preg_replace('/^```(?:json)?|```$/m', '', $text) ?? $text;

        $decoded = json_decode($text, true);

        if (is_array($decoded) && is_array($decoded['questions'] ?? null)) {
            return $decoded['questions'];
        }

        $lastComplete = strrpos($text, '}');

        if ($lastComplete === false) {
            return null;
        }

        $repaired = rtrim(substr($text, 0, $lastComplete + 1)).']}';
        $decoded = json_decode($repaired, true);

        return is_array($decoded) && is_array($decoded['questions'] ?? null) ? $decoded['questions'] : null;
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
            information or duplicating questions.

            Respond with a single JSON object of the exact shape
            {"questions": [{"question": "...", "options": ["...", "...", "...", "..."], "correct_option": 0, "explanation": "..."}]}
            and nothing else — no markdown, no commentary outside that object.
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
