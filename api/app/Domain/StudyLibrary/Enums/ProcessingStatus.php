<?php

namespace App\Domain\StudyLibrary\Enums;

/**
 * Tracks a Slides upload that isn't already a PDF through its background
 * conversion (see ConvertSlideToPdfJob). A material's processing_status is
 * null until an office-format file is uploaded, and null again once
 * conversion succeeds — Pending/Converting/Failed only ever exist in
 * between. PublishStudyMaterialAction refuses to publish while this is
 * anything but null, so a half-converted file can never reach students.
 */
enum ProcessingStatus: string
{
    case Pending = 'pending';
    case Converting = 'converting';
    case Failed = 'failed';
}
