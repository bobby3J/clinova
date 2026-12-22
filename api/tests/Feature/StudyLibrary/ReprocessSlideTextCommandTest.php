<?php

namespace Tests\Feature\StudyLibrary;

use App\Domain\StudyLibrary\Enums\ProcessingStatus;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReprocessSlideTextCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_refreshes_extracted_text_from_the_stored_pdf(): void
    {
        Storage::fake(config('filesystems.materials_disk'));
        Storage::disk(config('filesystems.materials_disk'))->put(
            'materials/deck.pdf',
            file_get_contents(base_path('tests/Fixtures/minimal-with-text.pdf'))
        );
        $material = StudyMaterial::factory()->slides()->create([
            'file_path' => 'materials/deck.pdf',
            'extracted_text' => 'stale mangled one line blob',
        ]);

        $this->artisan('study-library:reprocess-slide-text')->assertSuccessful();

        $this->assertSame('Hello Nursing World', $material->fresh()->extracted_text);
    }

    public function test_dry_run_reports_without_saving(): void
    {
        Storage::fake(config('filesystems.materials_disk'));
        Storage::disk(config('filesystems.materials_disk'))->put(
            'materials/deck.pdf',
            file_get_contents(base_path('tests/Fixtures/minimal-with-text.pdf'))
        );
        $material = StudyMaterial::factory()->slides()->create([
            'file_path' => 'materials/deck.pdf',
            'extracted_text' => 'stale mangled one line blob',
        ]);

        $this->artisan('study-library:reprocess-slide-text', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame('stale mangled one line blob', $material->fresh()->extracted_text);
    }

    public function test_it_leaves_non_slides_materials_untouched(): void
    {
        $material = StudyMaterial::factory()->create([
            'type' => 'note',
            'body' => 'Unrelated note content.',
        ]);

        $this->artisan('study-library:reprocess-slide-text')->assertSuccessful();

        $this->assertSame('Unrelated note content.', $material->fresh()->body);
    }

    public function test_it_skips_a_material_still_mid_conversion(): void
    {
        Storage::fake(config('filesystems.materials_disk'));
        $material = StudyMaterial::factory()->slides()->create([
            'file_path' => 'materials/deck.pptx',
            'processing_status' => ProcessingStatus::Pending,
            'extracted_text' => null,
        ]);

        $this->artisan('study-library:reprocess-slide-text')->assertSuccessful();

        $this->assertNull($material->fresh()->extracted_text);
    }

    public function test_it_skips_a_material_whose_file_is_missing_from_storage(): void
    {
        Storage::fake(config('filesystems.materials_disk'));
        $material = StudyMaterial::factory()->slides()->create([
            'file_path' => 'materials/missing.pdf',
            'extracted_text' => 'stale text',
        ]);

        $this->artisan('study-library:reprocess-slide-text')->assertSuccessful();

        $this->assertSame('stale text', $material->fresh()->extracted_text);
    }

    public function test_it_leaves_already_matching_text_unchanged(): void
    {
        Storage::fake(config('filesystems.materials_disk'));
        Storage::disk(config('filesystems.materials_disk'))->put(
            'materials/deck.pdf',
            file_get_contents(base_path('tests/Fixtures/minimal-with-text.pdf'))
        );
        $material = StudyMaterial::factory()->slides()->create([
            'file_path' => 'materials/deck.pdf',
            'extracted_text' => 'Hello Nursing World',
        ]);
        $material->updated_at = now()->subDay();
        $material->save();

        $this->artisan('study-library:reprocess-slide-text')->assertSuccessful();

        $this->assertTrue($material->fresh()->updated_at->lt(now()->subHours(23)));
    }
}
