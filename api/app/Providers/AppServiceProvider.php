<?php

namespace App\Providers;

use App\Domain\AiPractice\Contracts\QuestionGenerator;
use App\Domain\AiPractice\Generators\GeminiQuestionGenerator;
use App\Domain\AiPractice\Generators\GroqQuestionGenerator;
use App\Domain\Flashcards\Contracts\FlashcardGenerator;
use App\Domain\Flashcards\Generators\GeminiFlashcardGenerator;
use App\Domain\Flashcards\Generators\GroqFlashcardGenerator;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Real AI generation — see QuestionGenerator's docblock. Either
        // provider falls back to TemplateQuestionGenerator/
        // TemplateFlashcardGenerator internally on any API failure, so this
        // binding never needs a guard. Controlled by AI_PROVIDER rather than
        // hardcoded so a quota/outage on one provider is a config change,
        // not a deploy.
        $isGroq = strtolower(trim((string) config('services.ai_provider'))) === 'groq';

        $this->app->bind(QuestionGenerator::class, $isGroq ? GroqQuestionGenerator::class : GeminiQuestionGenerator::class);
        $this->app->bind(FlashcardGenerator::class, $isGroq ? GroqFlashcardGenerator::class : GeminiFlashcardGenerator::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Role-aware: a student's reset link must land on the student SPA,
        // not the admin console, and vice versa — the two are genuinely
        // separate apps on separate origins (see config/app.php's own
        // comment on frontend_url/student_frontend_url). $notifiable is
        // the User being reset; hasRole() is available since it's the
        // same model Spatie's HasRoles trait is applied to everywhere
        // else in this app.
        ResetPassword::createUrlUsing(function (object $notifiable, string $token) {
            $base = $notifiable->hasRole('student')
                ? config('app.student_frontend_url')
                : config('app.frontend_url');

            return $base."/password-reset/$token?email={$notifiable->getEmailForPasswordReset()}";
        });

        // Laravel's built-in /up route (bootstrap/app.php's health: '/up')
        // only confirms the app booted — it never touches the database on
        // its own. An uncaught exception from a DiagnosingHealth listener
        // is what turns /up into a real 500 (see
        // ApplicationBuilder::buildRoutingCallback()), so this one line is
        // what makes /up double as a genuine DB health check: both for
        // Render's own healthCheckPath and for an external uptime pinger
        // hitting /up to keep Supabase's database counted as active
        // (its pause clock tracks DB requests specifically, not just any
        // HTTP traffic reaching the app).
        Event::listen(DiagnosingHealth::class, fn () => DB::select('select 1'));
    }
}
