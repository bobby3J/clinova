<?php

namespace App\Domain\StudyLibrary\Http\Controllers;

use App\Domain\Shared\Support\PdfTextExtractor;
use App\Domain\StudyLibrary\Enums\ProcessingStatus;
use App\Domain\StudyLibrary\Models\StudyMaterial;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The other end of ConvertSlideToPdfJob — called once by the GitHub Actions
 * workflow it triggers (.github/workflows/convert-slide.yml), carrying
 * either the converted PDF or a failure reason. Reachable without
 * auth:sanctum (the caller is a workflow run, not a browser session); see
 * VerifyConversionCallbackSecret for what guards it instead.
 */
class SlideConversionCallbackController extends Controller
{
    public function __invoke(Request $request)
    {
        $validated = $request->validate([
            'material_id' => ['required', 'integer', 'exists:study_materials,id'],
            'status' => ['required', 'in:success,failed'],
            'file' => ['required_if:status,success', 'file', 'mimes:pdf'],
            'error' => ['required_if:status,failed', 'string'],
        ]);

        $material = StudyMaterial::findOrFail($validated['material_id']);

        if ($validated['status'] === 'failed') {
            $material->update([
                'processing_status' => ProcessingStatus::Failed,
                'processing_error' => Str::limit($validated['error'], 500),
            ]);

            return response()->noContent();
        }

        $disk = config('filesystems.materials_disk');
        $pdfBytes = $request->file('file')->get();

        // Same filename, new extension — the old office-format file is left
        // in place rather than deleted; harmless orphaned storage, and
        // keeping it means a conversion that looked fine but wasn't never
        // destroys the admin's only copy of what they uploaded.
        $newPath = Str::beforeLast($material->file_path, '.').'.pdf';

        Storage::disk($disk)->put($newPath, $pdfBytes);

        $material->update([
            'file_path' => $newPath,
            'extracted_text' => PdfTextExtractor::extract($pdfBytes),
            'processing_status' => null,
            'processing_error' => null,
        ]);

        return response()->noContent();
    }
}
