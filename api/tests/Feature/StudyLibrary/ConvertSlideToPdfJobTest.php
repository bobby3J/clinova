<?php

namespace Tests\Feature\StudyLibrary;

use App\Domain\StudyLibrary\Enums\ProcessingStatus;
use App\Domain\StudyLibrary\Jobs\ConvertSlideToPdfJob;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Exercises ConvertSlideToPdfJob directly against a faked Google OAuth/Drive
 * API — no HTTP route involved, since (like the CloudConvert version before
 * it) there's no callback endpoint; the job applies the result itself.
 */
class ConvertSlideToPdfJobTest extends TestCase
{
    use RefreshDatabase;

    private const GOOGLE_CONFIG = [
        'client_id' => 'test-client-id',
        'client_secret' => 'test-client-secret',
        'refresh_token' => 'test-refresh-token',
    ];

    public function test_it_fails_without_oauth_credentials(): void
    {
        config(['services.google_drive' => ['client_id' => null, 'client_secret' => null, 'refresh_token' => null]]);
        $material = StudyMaterial::factory()->slides()->processing()->create();

        $this->expectException(RuntimeException::class);

        (new ConvertSlideToPdfJob($material->id))->handle();
    }

    public function test_it_does_nothing_if_the_material_is_no_longer_processing(): void
    {
        Http::fake();
        $material = StudyMaterial::factory()->slides()->create(); // not processing

        (new ConvertSlideToPdfJob($material->id))->handle();

        Http::assertNothingSent();
    }

    public function test_it_fails_fast_on_an_unsupported_extension_without_any_http_calls(): void
    {
        config(['services.google_drive' => self::GOOGLE_CONFIG]);
        Http::fake();

        $material = StudyMaterial::factory()->slides()->processing()->create([
            'file_path' => 'materials/original.xlsx',
        ]);

        (new ConvertSlideToPdfJob($material->id))->handle();

        Http::assertNothingSent();
        $material->refresh();
        $this->assertSame(ProcessingStatus::Failed, $material->processing_status);
        $this->assertStringContainsString('Unsupported file type', $material->processing_error);
    }

    public function test_it_converts_and_updates_the_material_on_success(): void
    {
        Storage::fake(config('filesystems.materials_disk'));
        config(['services.google_drive' => self::GOOGLE_CONFIG]);

        $pdfBytes = file_get_contents(base_path('tests/Fixtures/minimal-with-text.pdf'));

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'test-access-token', 'expires_in' => 3600]),
            'www.googleapis.com/upload/drive/v3/files*' => Http::response(['id' => 'drive-file-1']),
            'www.googleapis.com/drive/v3/files/*' => Http::response($pdfBytes, 200, ['Content-Type' => 'application/pdf']),
            '*' => Http::response('FAKE_OFFICE_FILE_BYTES'),
        ]);

        $material = StudyMaterial::factory()->slides()->processing()->create([
            'file_path' => 'materials/original.pptx',
        ]);

        (new ConvertSlideToPdfJob($material->id))->handle();

        $material->refresh();
        $this->assertNull($material->processing_status);
        $this->assertNull($material->processing_error);
        $this->assertSame('materials/original.pdf', $material->file_path);
        $this->assertSame('Hello Nursing World', $material->extracted_text);
        Storage::disk(config('filesystems.materials_disk'))->assertExists('materials/original.pdf');

        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_contains((string) $request->url(), 'drive-file-1'));
    }

    public function test_it_marks_the_material_failed_on_a_drive_export_error(): void
    {
        config(['services.google_drive' => self::GOOGLE_CONFIG]);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'test-access-token', 'expires_in' => 3600]),
            'www.googleapis.com/upload/drive/v3/files*' => Http::response(['id' => 'drive-file-2']),
            'www.googleapis.com/drive/v3/files/*' => Http::response('Internal error', 500),
            '*' => Http::response('FAKE_OFFICE_FILE_BYTES'),
        ]);

        $material = StudyMaterial::factory()->slides()->processing()->create([
            'file_path' => 'materials/original.docx',
        ]);

        (new ConvertSlideToPdfJob($material->id))->handle();

        $material->refresh();
        $this->assertSame(ProcessingStatus::Failed, $material->processing_status);
        $this->assertStringContainsString('Google Drive export failed', $material->processing_error);
    }

    public function test_an_export_size_limit_error_gets_a_friendly_message(): void
    {
        config(['services.google_drive' => self::GOOGLE_CONFIG]);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'test-access-token', 'expires_in' => 3600]),
            'www.googleapis.com/upload/drive/v3/files*' => Http::response(['id' => 'drive-file-3']),
            'www.googleapis.com/drive/v3/files/*' => Http::response(['error' => ['errors' => [['reason' => 'exportSizeLimitExceeded']]]], 403),
            '*' => Http::response('FAKE_OFFICE_FILE_BYTES'),
        ]);

        $material = StudyMaterial::factory()->slides()->processing()->create([
            'file_path' => 'materials/original.pptx',
        ]);

        (new ConvertSlideToPdfJob($material->id))->handle();

        $this->assertStringContainsString("Drive's export limit is 10MB", $material->fresh()->processing_error);
    }
}
