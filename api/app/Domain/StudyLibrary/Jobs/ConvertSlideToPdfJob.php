<?php

namespace App\Domain\StudyLibrary\Jobs;

use App\Domain\StudyLibrary\Enums\ProcessingStatus;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Doesn't run LibreOffice itself — it only *triggers* a GitHub Actions
 * workflow on this repo (see .github/workflows/convert-slide.yml) and then
 * returns. That workflow does the actual conversion on GitHub's own
 * runner and calls SlideConversionCallbackController when it's done,
 * which is what actually updates the material's file_path/processing_status.
 * This job's own job queue is itself still running inside the API's
 * container (see docker/supervisord.conf) — safe to do, since triggering a
 * workflow is a single lightweight HTTP call, not the memory-heavy part.
 */
class ConvertSlideToPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(private readonly int $studyMaterialId)
    {
    }

    public function handle(): void
    {
        $material = StudyMaterial::find($this->studyMaterialId);

        // Deleted (or already re-uploaded as a plain PDF) before this ran —
        // nothing left to convert.
        if (! $material || ! $material->isProcessing()) {
            return;
        }

        $config = config('services.github_actions');

        if (! $config['token'] || ! $config['callback_secret']) {
            throw new RuntimeException('GITHUB_ACTIONS_TOKEN / CONVERSION_CALLBACK_SECRET are not configured.');
        }

        $fileUrl = $material->resolvedFileUrl();
        $extension = pathinfo($material->file_path, PATHINFO_EXTENSION);

        // workflow_dispatch inputs show up in this public repo's Actions
        // UI/logs to anyone — material_id and file_url are fine (the file
        // is already on a publicly-readable storage bucket, same as every
        // other Slides deck), but the callback secret deliberately never
        // travels this way. It lives only as a GitHub Actions repo secret,
        // referenced by the workflow itself as ${{ secrets.* }}.
        $response = Http::withToken($config['token'])
            ->timeout(30)
            ->post("https://api.github.com/repos/{$config['repo']}/actions/workflows/{$config['workflow']}/dispatches", [
                'ref' => $config['ref'],
                'inputs' => [
                    'material_id' => (string) $material->id,
                    'file_url' => $fileUrl,
                    'extension' => $extension,
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException("Failed to trigger conversion workflow: HTTP {$response->status()} {$response->body()}");
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Failed to start slide deck conversion.', [
            'study_material_id' => $this->studyMaterialId,
            'error' => $exception?->getMessage(),
        ]);

        StudyMaterial::whereKey($this->studyMaterialId)->update([
            'processing_status' => ProcessingStatus::Failed->value,
            'processing_error' => 'Could not start the conversion — '.($exception?->getMessage() ?? 'unknown error'),
        ]);
    }
}
