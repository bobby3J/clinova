<?php

namespace Tests\Unit;

use App\Domain\Flashcards\Generators\TemplateFlashcardGenerator;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use Tests\TestCase;

class TemplateFlashcardGeneratorTest extends TestCase
{
    public function test_it_never_blanks_a_line_containing_an_email_address(): void
    {
        $material = new StudyMaterial(['title' => 'Deck', 'type' => 'slides']);
        $material->extracted_text = "Caleb Kesse (PhD)\nEmail: calebuse@yahoo.com\nCarbohydrates are the most abundant biomolecules on earth.";

        $cards = (new TemplateFlashcardGenerator)->generate($material, 10);

        $this->assertNotEmpty($cards);
        foreach ($cards as $card) {
            $this->assertStringNotContainsString('calebuse@yahoo.com', $card['question']);
            $this->assertStringNotContainsString('Email', $card['question']);
        }
    }

    public function test_it_never_blanks_a_title_slides_author_credit_line(): void
    {
        $material = new StudyMaterial(['title' => 'Deck', 'type' => 'slides']);
        $material->extracted_text = "Caleb Kesse Firempong (PhD)\nCarbohydrates are the most abundant biomolecules on earth.";

        $cards = (new TemplateFlashcardGenerator)->generate($material, 10);

        foreach ($cards as $card) {
            $this->assertStringNotContainsString('Firempong', $card['question']);
            $this->assertStringNotContainsString('Caleb', $card['question']);
        }
    }

    /** See TemplateQuestionGeneratorTest's own version of this for why. */
    public function test_it_never_produces_a_card_that_is_only_a_blank(): void
    {
        $material = new StudyMaterial(['title' => 'Deck', 'type' => 'slides']);
        $material->extracted_text = "Glcα1-4Glc-α1-4Glcα1\nCarbohydrates are the most abundant biomolecules on earth.";

        $cards = (new TemplateFlashcardGenerator)->generate($material, 10);

        foreach ($cards as $card) {
            $this->assertNotSame('Fill in the blank (from "Deck"): "_____"', $card['question']);
        }
    }
}
