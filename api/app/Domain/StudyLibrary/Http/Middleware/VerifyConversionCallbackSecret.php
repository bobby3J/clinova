<?php

namespace App\Domain\StudyLibrary\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stands in for auth:sanctum on SlideConversionCallbackController's route —
 * the caller there is a GitHub Actions workflow, not a logged-in user, so
 * there's no session/token to check. hash_equals (not ===) avoids a timing
 * side-channel on the comparison; the secret itself is a repo secret on the
 * GitHub Actions side (see .github/workflows/convert-slide.yml), never a
 * workflow_dispatch input, since this repo is public and those are visible
 * to anyone.
 */
class VerifyConversionCallbackSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('services.github_actions.callback_secret');
        $provided = (string) $request->header('X-Callback-Secret', '');

        if (! $expected || ! hash_equals($expected, $provided)) {
            abort(403, 'Invalid callback secret.');
        }

        return $next($request);
    }
}
