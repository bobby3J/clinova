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
}
