<?php

namespace App\Console\Commands;

use App\Domain\Shared\Support\PdfTextExtractor;
use App\Domain\StudyLibrary\Enums\MaterialType;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * PdfTextExtractor used to collapse line breaks, merging a slide deck's
 * bullets into one run-on blob with almost nothing left for the quiz/
 * flashcard generators to split on (see that class's own docblock for the
 * fix). That fix only changes text extracted from here on — a Slides
 * material uploaded before it already has the mangled text permanently
 * stored on extracted_text, which doesn't re-derive itself just because
 * the extractor's code changed. This re-reads each such material's PDF
 * straight from storage and re-runs extraction to catch existing rows up.
 *
 * Safe to run any number of times: read-only against storage, only ever
 * writes the one column, and only touches rows whose text actually
 * changed. Materials mid-conversion (file_path still pointing at the
 * original office file, not a PDF yet) are skipped rather than
 * text-extracted as garbage.
 */
class ReprocessSlideTextCommand extends Command
{
    protected $signature = 'study-library:reprocess-slide-text {--dry-run : Report what would change without saving it}';

    protected $description = "Re-run PdfTextExtractor against every Slides material's stored PDF and refresh extracted_text";

    public function handle(): int
    {
        $disk = config('filesystems.materials_disk');
        $dryRun = (bool) $this->option('dry-run');

        $materials = StudyMaterial::query()
            ->where('type', MaterialType::Slides)
            ->whereNotNull('file_path')
            ->whereNull('processing_status')
            ->get();

        $this->info("Found {$materials->count()} Slides material(s) with a stored PDF.");

        $updated = 0;
        $unchanged = 0;
        $missing = 0;

        foreach ($materials as $material) {
            if (! str_ends_with(strtolower($material->file_path), '.pdf')) {
                continue;
            }

            if (! Storage::disk($disk)->exists($material->file_path)) {
                $this->warn("  [{$material->id}] {$material->title} — file missing on disk, skipped.");
                $missing++;

                continue;
            }

            $bytes = Storage::disk($disk)->get($material->file_path);
            $text = PdfTextExtractor::extract($bytes);

            if ($text === (string) $material->extracted_text) {
                $unchanged++;

                continue;
            }

            $this->line("  [{$material->id}] {$material->title} — ".
                strlen((string) $material->extracted_text).' chars -> '.strlen($text).' chars');

            if (! $dryRun) {
                $material->update(['extracted_text' => $text]);
            }

            $updated++;
        }

        $this->info($dryRun
            ? "Dry run: {$updated} would be updated, {$unchanged} unchanged, {$missing} missing."
            : "{$updated} updated, {$unchanged} unchanged, {$missing} missing.");

        return self::SUCCESS;
    }
}
