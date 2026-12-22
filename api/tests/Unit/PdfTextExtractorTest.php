<?php

namespace Tests\Unit;

use App\Domain\Shared\Support\PdfTextExtractor;
use Tests\TestCase;

class PdfTextExtractorTest extends TestCase
{
    public function test_it_extracts_text_from_a_real_pdfs_text_layer(): void
    {
        $bytes = file_get_contents(base_path('tests/Fixtures/minimal-with-text.pdf'));

        $this->assertSame('Hello Nursing World', PdfTextExtractor::extract($bytes));
    }

    public function test_it_returns_an_empty_string_for_garbage_input_instead_of_throwing(): void
    {
        $this->assertSame('', PdfTextExtractor::extract('not a real pdf'));
    }

    public function test_it_truncates_very_long_extracted_text(): void
    {
        $bytes = file_get_contents(base_path('tests/Fixtures/minimal-with-long-text.pdf'));

        $result = PdfTextExtractor::extract($bytes);

        $this->assertSame(20000, strlen($result));
    }

    public function test_sanitize_strips_private_use_area_glyphs(): void
    {
        $text = "\u{E000}Major form of stored energy";

        $this->assertSame('Major form of stored energy', PdfTextExtractor::sanitize($text));
    }

    public function test_sanitize_strips_supplementary_private_use_area_glyphs(): void
    {
        $text = "Carbohydrates \u{F0000}are\u{100000} essential";

        $this->assertSame('Carbohydrates are essential', PdfTextExtractor::sanitize($text));
    }

    public function test_sanitize_strips_stray_control_characters(): void
    {
        $text = "Glucose\x0Bis a monosaccharide\x1F";

        $this->assertSame('Glucoseis a monosaccharide', PdfTextExtractor::sanitize($text));
    }
}
