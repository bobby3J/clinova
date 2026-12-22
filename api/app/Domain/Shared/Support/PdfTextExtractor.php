<?php

namespace App\Domain\Shared\Support;

use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Pulls plain text out of a PDF's own text layer, no network call involved —
 * used so a Slides upload's content can be sent to Gemini (and to the
 * template fallback) as a lightweight text prompt instead of the raw PDF
 * bytes. A text-only Gemini request comes back in a few seconds; the
 * equivalent request with the whole PDF inlined is far heavier server-side
 * and is what was timing out / hitting 503s during a demand spike — this
 * sidesteps that entirely for any deck that isn't scanned images.
 *
 * Deliberately only ever returns a string, never throws — a corrupt file,
 * a scanned/image-only PDF with no text layer, or any parser error should
 * just mean "no extracted text," the same as an empty body on a Note.
 *
 * Collapses horizontal whitespace only — line breaks are kept. A slide
 * deck's bullets rarely end in sentence punctuation, so the line break
 * between them is the only boundary that exists; collapsing it (the old
 * behaviour) merged an entire deck into one run-on blob that the question/
 * flashcard generators' sentence-splitting could barely find anything
 * usable in. Keeping lines intact lets each bullet be treated as its own
 * unit downstream.
 */
class PdfTextExtractor
{
    private const MAX_CHARS = 20000;

    public static function extract(string $bytes): string
    {
        try {
            $text = (new Parser)->parseContent($bytes)->getText();
        } catch (Throwable) {
            return '';
        }

        return self::sanitize($text);
    }

    /**
     * Custom slide-deck fonts often map their bullet/icon glyphs to codepoints
     * with no real character behind them — smalot/pdfparser passes those
     * through as-is, and they land in generated quiz content as a literal
     * "tofu box" (e.g. an answer option reading "□Major"). Stripping the
     * Unicode Private Use Areas (plus stray control characters) removes that
     * junk before it ever reaches a generator.
     */
    public static function sanitize(string $text): string
    {
        $text = preg_replace('/[\x{E000}-\x{F8FF}\x{F0000}-\x{FFFFD}\x{100000}-\x{10FFFD}]/u', '', $text) ?? $text;
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text) ?? $text;
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? '';

        $lines = collect(preg_split('/\r\n|\r|\n/', $text))
            ->map(fn ($line) => trim($line))
            ->filter(fn ($line) => $line !== '');

        return mb_substr($lines->implode("\n"), 0, self::MAX_CHARS);
    }
}
