<?php

namespace Tests\Unit;

use App\Domain\AiPractice\Generators\TemplateQuestionGenerator;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use App\Domain\StudyLibrary\Models\Topic;
use Tests\TestCase;

class TemplateQuestionGeneratorTest extends TestCase
{
    public function test_it_never_blanks_a_line_containing_an_email_address(): void
    {
        $material = new StudyMaterial(['title' => 'Deck', 'type' => 'slides']);
        $material->extracted_text = "Caleb Kesse (PhD)\nEmail: calebuse@yahoo.com\nCarbohydrates are the most abundant biomolecules on earth.";

        $result = (new TemplateQuestionGenerator)->generate(
            new Topic(['name' => 'Topic']),
            collect([$material]),
            50,
        );

        $this->assertFalse($result['from_ai']);
        $this->assertNotEmpty($result['questions']);
        foreach ($result['questions'] as $question) {
            $this->assertStringNotContainsString('calebuse@yahoo.com', $question['question']);
            $this->assertStringNotContainsString('Email', $question['question']);
        }
    }

    public function test_it_never_offers_an_email_address_as_a_distractor_option(): void
    {
        $material = new StudyMaterial(['title' => 'Deck', 'type' => 'slides']);
        $material->extracted_text = "Caleb Kesse (PhD)\nEmail: calebuse@yahoo.com\nDisaccharides are the simplest oligosaccharides in the diet.";

        $result = (new TemplateQuestionGenerator)->generate(
            new Topic(['name' => 'Topic']),
            collect([$material]),
            50,
        );

        foreach ($result['questions'] as $question) {
            $this->assertNotContains('calebuse@yahoo.com', $question['options']);
        }
    }

    public function test_it_never_blanks_a_title_slides_author_credit_line(): void
    {
        $material = new StudyMaterial(['title' => 'Deck', 'type' => 'slides']);
        $material->extracted_text = "Caleb Kesse Firempong (PhD)\nCarbohydrates are the most abundant biomolecules on earth.";

        $result = (new TemplateQuestionGenerator)->generate(
            new Topic(['name' => 'Topic']),
            collect([$material]),
            50,
        );

        foreach ($result['questions'] as $question) {
            $this->assertStringNotContainsString('Firempong', $question['question']);
            $this->assertStringNotContainsString('Caleb', $question['question']);
        }
    }

    public function test_it_still_blanks_an_ordinary_sentence_that_mentions_a_credential_in_passing(): void
    {
        $material = new StudyMaterial(['title' => 'Deck', 'type' => 'slides']);
        $material->extracted_text = 'The patient was assisted by a Registered Nurse (RN) during the procedure.';

        $result = (new TemplateQuestionGenerator)->generate(
            new Topic(['name' => 'Topic']),
            collect([$material]),
            50,
        );

        $this->assertNotEmpty($result['questions']);
    }

    /**
     * str_word_count() and the whitespace tokenizer used to build the
     * blanked sentence disagreed on lines with embedded symbols (a Greek
     * letter + hyphen + digits reads as multiple "words" to the former but
     * is one single whitespace token) — a line that was really just one
     * token could pass the old floor and come out as a question that was
     * nothing but "_____".
     */
    public function test_it_never_produces_a_question_that_is_only_a_blank(): void
    {
        $material = new StudyMaterial(['title' => 'Deck', 'type' => 'slides']);
        $material->extracted_text = "Glcα1-4Glc-α1-4Glcα1\nCarbohydrates are the most abundant biomolecules on earth.";

        $result = (new TemplateQuestionGenerator)->generate(
            new Topic(['name' => 'Topic']),
            collect([$material]),
            50,
        );

        foreach ($result['questions'] as $question) {
            $this->assertNotSame('Fill in the blank (from "Deck"): "_____"', $question['question']);
        }
    }
}
