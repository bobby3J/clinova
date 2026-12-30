<?php

namespace App\Domain\StudyLibrary\Jobs;

use App\Domain\Shared\Support\PdfTextExtractor;
use App\Domain\StudyLibrary\Enums\ProcessingStatus;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Converts an uploaded office-format Slides file (pptx/docx/...) to PDF via
 * the Google Drive API — uploads the file with its target mimeType set to
 * the matching native Google Slides/Docs type (which makes Drive convert it
 * on upload), then exports that straight to PDF, then deletes the temporary
 * Drive copy. No LibreOffice running in-process here, which is why this
 * goes through an external service at all — that footprint is too heavy for
 * Render's free container.
 *
 * Drive's free "Standard Tier" (5,000 requests/day/project, no Cloud Billing
 * account needed) replaced an earlier CloudConvert-based version, which
 * itself replaced a GitHub Actions workflow — GitHub started requiring a
 * verified payment method before Actions can run at all, and CloudConvert's
 * free plan (10 credits/day) proved too tight in practice. Authenticates as
 * a real Google account via a long-lived OAuth refresh token (obtained once,
 * outside this app — see docs/DEPLOYMENT.md) rather than a service account,
 * since plain service accounts get zero Drive storage quota of their own.
 *
 * One real limit worth knowing: Drive's export endpoint caps the *output*
 * PDF at 10MB — fine for ordinary lecture slide decks, but a very
 * image-heavy deck could exceed it. See markFailed()'s size-limit message
 * for what the admin sees if that happens.
 */
class ConvertSlideToPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    // A failure here (bad credentials, file too large, unsupported type)
    // will fail the exact same way again — retrying wastes a Drive API
    // call and leaves the material "pending" for longer, with nothing an
    // automatic retry can fix that a manual re-upload can't.
    public int $tries = 1;

    public int $timeout = 90;

    private const TARGET_MIME_TYPES = [
        'ppt' => 'application/vnd.google-apps.presentation',
        'pptx' => 'application/vnd.google-apps.presentation',
        'doc' => 'application/vnd.google-apps.document',
        'docx' => 'application/vnd.google-apps.document',
    ];

    private const SOURCE_MIME_TYPES = [
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    public function __construct(private readonly int $studyMaterialId) {}

    public function handle(): void
    {
        $material = StudyMaterial::find($this->studyMaterialId);

        // TEMP DIAGNOSTIC — remove once the stuck-at-pending issue is found.
        error_log('[ConvertSlideToPdfJob] start material_id='.$this->studyMaterialId
            .' found='.($material ? 'yes' : 'no')
            .' processing_status='.($material?->processing_status?->value ?? 'null'));

        // Deleted (or already re-uploaded as a plain PDF) before this ran —
        // nothing left to convert.
        if (! $material || ! $material->isProcessing()) {
            error_log('[ConvertSlideToPdfJob] early return: not processing');

            return;
        }

        $config = config('services.google_drive');

        error_log('[ConvertSlideToPdfJob] config present: client_id='.(! empty($config['client_id']) ? 'yes' : 'no')
            .' client_secret='.(! empty($config['client_secret']) ? 'yes' : 'no')
            .' refresh_token='.(! empty($config['refresh_token']) ? 'yes' : 'no'));

        if (! $config['client_id'] || ! $config['client_secret'] || ! $config['refresh_token']) {
            throw new RuntimeException('Google Drive OAuth credentials are not configured.');
        }

        $extension = strtolower(pathinfo($material->file_path, PATHINFO_EXTENSION));

        error_log('[ConvertSlideToPdfJob] file_path='.$material->file_path.' extension='.$extension);

        if (! isset(self::TARGET_MIME_TYPES[$extension])) {
            $this->markFailed($material, "Unsupported file type for conversion: .{$extension}");

            return;
        }

        $material->update(['processing_status' => ProcessingStatus::Converting]);

        $accessToken = $this->getAccessToken($config);

        error_log('[ConvertSlideToPdfJob] got access token, length='.strlen($accessToken));

        $sourceResponse = Http::timeout(60)->get($material->resolvedFileUrl());

        error_log('[ConvertSlideToPdfJob] source download url='.$material->resolvedFileUrl()
            .' status='.$sourceResponse->status().' bytes='.strlen($sourceResponse->body()));

        $fileBytes = $sourceResponse->body();

        $driveFileId = null;

        try {
            $uploaded = $this->uploadAndConvert($accessToken, $material, $extension, $fileBytes);

            error_log('[ConvertSlideToPdfJob] drive upload status='.$uploaded->status().' body='.substr($uploaded->body(), 0, 300));

            if ($uploaded->failed()) {
                $this->markFailed($material, "Google Drive upload failed: HTTP {$uploaded->status()} {$uploaded->body()}");

                return;
            }

            $driveFileId = $uploaded->json('id');

            $exported = Http::withToken($accessToken)->timeout(60)
                ->get("https://www.googleapis.com/drive/v3/files/{$driveFileId}/export", [
                    'mimeType' => 'application/pdf',
                ]);

            error_log('[ConvertSlideToPdfJob] drive export status='.$exported->status().' bytes='.strlen($exported->body()));

            if ($exported->failed()) {
                $this->markFailed($material, $this->describeExportFailure($exported));

                return;
            }

            $pdfBytes = $exported->body();
            $disk = config('filesystems.materials_disk');

            // Same filename, new extension — the old office-format file is
            // left in place rather than deleted; harmless orphaned storage,
            // and keeping it means a conversion that looked fine but wasn't
            // never destroys the admin's only copy of what they uploaded.
            $newPath = Str::beforeLast($material->file_path, '.').'.pdf';

            Storage::disk($disk)->put($newPath, $pdfBytes);

            $material->update([
                'file_path' => $newPath,
                'extracted_text' => PdfTextExtractor::extract($pdfBytes),
                'processing_status' => null,
                'processing_error' => null,
            ]);
        } finally {
            if ($driveFileId) {
                Http::withToken($accessToken)->delete("https://www.googleapis.com/drive/v3/files/{$driveFileId}");
            }
        }
    }

    /**
     * @param  array{client_id: ?string, client_secret: ?string, refresh_token: ?string}  $config
     */
    private function getAccessToken(array $config): string
    {
        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'refresh_token' => $config['refresh_token'],
            'grant_type' => 'refresh_token',
        ]);

        $accessToken = $response->json('access_token');

        if ($response->failed() || ! $accessToken) {
            throw new RuntimeException("Failed to refresh Google access token: HTTP {$response->status()} {$response->body()}");
        }

        return $accessToken;
    }

    /**
     * Drive's own multipart/related upload format — two parts (JSON
     * metadata, then raw file bytes), not the multipart/form-data shape
     * Http::attach() builds, so the body is assembled by hand here. Setting
     * the metadata's mimeType to the Google-native type while the media
     * part carries the original office mimetype is what makes Drive
     * convert the file as part of the upload itself.
     */
    private function uploadAndConvert(string $accessToken, StudyMaterial $material, string $extension, string $fileBytes): Response
    {
        $boundary = 'clinova_'.Str::random(20);

        $metadata = json_encode([
            'name' => basename($material->file_path),
            'mimeType' => self::TARGET_MIME_TYPES[$extension],
        ]);

        $body = "--{$boundary}\r\n".
            "Content-Type: application/json; charset=UTF-8\r\n\r\n".
            $metadata."\r\n".
            "--{$boundary}\r\n".
            'Content-Type: '.self::SOURCE_MIME_TYPES[$extension]."\r\n\r\n".
            $fileBytes."\r\n".
            "--{$boundary}--";

        return Http::withToken($accessToken)
            ->withBody($body, "multipart/related; boundary={$boundary}")
            ->timeout(60)
            ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart');
    }

    private function describeExportFailure(Response $exported): string
    {
        $body = strtolower($exported->body());

        if (Str::contains($body, ['exportsizelimitexceeded', 'too large', '10 mb', '10mb'])) {
            return "This file is too large to convert — Google Drive's export limit is 10MB. ".
                'Try splitting the deck into smaller files, or upload a PDF directly.';
        }

        return "Google Drive export failed: HTTP {$exported->status()} {$exported->body()}";
    }

    private function markFailed(StudyMaterial $material, string $message): void
    {
        $material->update([
            'processing_status' => ProcessingStatus::Failed,
            'processing_error' => Str::limit($message, 500),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Failed to convert slide deck to PDF.', [
            'study_material_id' => $this->studyMaterialId,
            'error' => $exception?->getMessage(),
        ]);

        StudyMaterial::whereKey($this->studyMaterialId)->update([
            'processing_status' => ProcessingStatus::Failed->value,
            'processing_error' => Str::limit('Could not convert the file — '.($exception?->getMessage() ?? 'unknown error'), 500),
        ]);
    }
}
