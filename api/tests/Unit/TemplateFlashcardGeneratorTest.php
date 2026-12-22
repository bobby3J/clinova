<?php

namespace Tests\Unit;

use App\Domain\Flashcards\Generators\TemplateFlashcardGenerator;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use Tests\TestCase;

class TemplateFlashcardGeneratorTest extends TestCase
{
    public function test_it_never_turns_a_line_containing_an_email_address_into_a_card(): void
    {
        $material = new StudyMaterial(['title' => 'Deck', 'type' => 'slides']);
        $material->extracted_text = "Caleb Kesse (PhD)\nEmail: calebuse@yahoo.com\nCarbohydrates are the most abundant biomolecules on earth.";

        $cards = (new TemplateFlashcardGenerator)->generate($material, 10);

        $this->assertNotEmpty($cards);
        foreach ($cards as $card) {
            $this->assertStringNotContainsString('calebuse@yahoo.com', $card['content']);
            $this->assertStringNotContainsString('Email', $card['content']);
        }
    }

    public function test_it_never_turns_a_title_slides_author_credit_line_into_a_card(): void
    {
        $material = new StudyMaterial(['title' => 'Deck', 'type' => 'slides']);
        $material->extracted_text = "Caleb Kesse Firempong (PhD)\nCarbohydrates are the most abundant biomolecules on earth.";

        $cards = (new TemplateFlashcardGenerator)->generate($material, 10);

        foreach ($cards as $card) {
            $this->assertStringNotContainsString('Firempong', $card['content']);
            $this->assertStringNotContainsString('Caleb', $card['content']);
        }
    }

    public function test_it_produces_a_card_for_a_qualifying_sentence(): void
    {
        $material = new StudyMaterial(['title' => 'Deck', 'type' => 'slides']);
        $material->extracted_text = 'Carbohydrates are the most abundant biomolecules on earth.';

        $cards = (new TemplateFlashcardGenerator)->generate($material, 10);

        $this->assertNotEmpty($cards);
        $this->assertSame('Carbohydrates are the most abundant biomolecules on earth.', $cards[0]['content']);
    }
}
