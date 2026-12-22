<?php

namespace Database\Factories;

use App\Domain\Flashcards\Models\Flashcard;
use App\Domain\Flashcards\Models\FlashcardDeck;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Flashcard>
 */
class FlashcardFactory extends Factory
{
    private const STUDY_POINTS = [
        'Normal adult resting heart rate ranges from 60-100 beats per minute.',
        'The first-line treatment for anaphylaxis is intramuscular epinephrine.',
        'Normal fasting blood glucose ranges from 70-100 mg/dL.',
        'The Apgar score has five components: Appearance, Pulse, Grimace, Activity, and Respiration.',
        'Postpartum hemorrhage is defined as blood loss >500mL vaginal or >1000mL cesarean, with hypotension and tachycardia.',
    ];

    public function definition(): array
    {
        return [
            'deck_id' => FlashcardDeck::factory(),
            'content' => fake()->randomElement(self::STUDY_POINTS),
            'order' => fake()->numberBetween(0, 10),
        ];
    }
}
