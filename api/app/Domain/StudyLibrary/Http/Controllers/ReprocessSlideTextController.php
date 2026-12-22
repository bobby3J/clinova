<?php

namespace App\Domain\StudyLibrary\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Artisan;

/**
 * TEMPORARY — exists only so study-library:reprocess-slide-text can be
 * triggered once against production, since Render's free tier has no Shell
 * access to run an artisan command directly (see docker/entrypoint.sh's own
 * comment on why app:ensure-admin exists for the same reason). Remove this
 * controller and its route once that one-off run is done.
 */
class ReprocessSlideTextController extends Controller
{
    public function __invoke(): array
    {
        $exitCode = Artisan::call('study-library:reprocess-slide-text');

        return [
            'exit_code' => $exitCode,
            'output' => Artisan::output(),
        ];
    }
}
