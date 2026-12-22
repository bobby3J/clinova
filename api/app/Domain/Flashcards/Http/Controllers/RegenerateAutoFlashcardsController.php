<?php

namespace App\Domain\Flashcards\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Artisan;

/**
 * Temporary, one-off trigger for flashcards:regenerate-auto-decks on
 * Render's free tier, which has no shell access. Delete this controller and
 * its route once the current regeneration pass is done.
 */
class RegenerateAutoFlashcardsController extends Controller
{
    public function __invoke()
    {
        Artisan::call('flashcards:regenerate-auto-decks');

        return response()->json([
            'exit_code' => 0,
            'output' => Artisan::output(),
        ]);
    }
}
