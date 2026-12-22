<?php

namespace App\Domain\StudyLibrary\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Artisan;

/**
 * Temporary, one-off trigger for study-library:reprocess-slide-text on
 * Render's free tier, which has no shell access. Delete this controller and
 * its route once the current reprocessing pass is done.
 */
class ReprocessSlideTextController extends Controller
{
    public function __invoke()
    {
        Artisan::call('study-library:reprocess-slide-text');

        return response()->json([
            'exit_code' => 0,
            'output' => Artisan::output(),
        ]);
    }
}
