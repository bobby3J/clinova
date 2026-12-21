<?php

namespace Database\Factories;

use App\Domain\Shared\Enums\ContentStatus;
use App\Domain\StudyLibrary\Enums\MaterialType;
use App\Domain\StudyLibrary\Enums\ProcessingStatus;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use App\Domain\StudyLibrary\Models\Topic;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudyMaterial>
 */
class StudyMaterialFactory extends Factory
{
    public function definition(): array
    {
        return [
            'topic_id' => Topic::factory(),
            'created_by' => null,
            'type' => fake()->randomElement(MaterialType::cases()),
            'title' => fake()->sentence(4),
            // body/url/file_path/duration_minutes are deliberately absent
            // here — they depend on whatever 'type' ends up being, and a
            // caller's own create(['type' => ...]) override (applied after
            // this array, as its own state) wins the merge but can't
            // un-set fields this method already filled in based on the
            // random type it rolled before that override existed. See
            // configure()'s afterMaking() below, which runs once every
            // override (explicit or via a state like slides()/tip()) has
            // already been applied to the in-memory model, so it's the one
            // place that can reliably look at the FINAL type.
            'status' => ContentStatus::Draft,
        ];
    }

    /**
     * Note/Tip carry their content as text, video/audio carry a pasted URL,
     * Slides carries an uploaded file_path — exactly one of the three ever
     * makes sense per row. Runs after every state/override has already set
     * 'type' (or hasn't — then definition()'s random pick stands), filling
     * in whichever field(s) that final type needs and still has none for,
     * and clearing whichever it doesn't — this is what makes
     * StudyMaterial::factory()->create(['type' => 'note']) reliably produce
     * a consistent row regardless of what the random type would've needed.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (StudyMaterial $material) {
            $isTextBased = in_array($material->type, [MaterialType::Note, MaterialType::Tip], true);
            $isFileBased = $material->type === MaterialType::Slides;

            $material->body = $isTextBased ? ($material->body ?? fake()->paragraphs(3, true)) : null;
            $material->url = (! $isTextBased && ! $isFileBased) ? ($material->url ?? fake()->url()) : null;
            $material->file_path = $isFileBased ? ($material->file_path ?? 'materials/'.fake()->uuid().'.pdf') : null;
            $material->duration_minutes = $isTextBased ? null : ($material->duration_minutes ?? fake()->numberBetween(3, 45));
        });
    }

    /**
     * State: an uploaded slide deck. Usage: StudyMaterial::factory()->slides()->create().
     */
    public function slides(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => MaterialType::Slides,
        ]);
    }

    /**
     * State: a Slides upload still waiting on (or stuck in) background
     * conversion from an office format to PDF.
     * Usage: StudyMaterial::factory()->slides()->processing()->create().
     */
    public function processing(): static
    {
        return $this->state(fn (array $attributes) => [
            'processing_status' => ProcessingStatus::Pending,
        ]);
    }

    /**
     * State: a material that's gone through review and is live for students.
     * Usage: StudyMaterial::factory()->published()->create().
     */
    public function published(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ContentStatus::Published,
            'published_at' => now(),
        ]);
    }

    /**
     * State: a lecturer-authored exam tip, text-based like a note.
     * Usage: StudyMaterial::factory()->tip()->create().
     */
    public function tip(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => MaterialType::Tip,
        ]);
    }
}
