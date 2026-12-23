<?php

namespace App\Providers;

use App\Services\AuthService;
use App\Services\ExamIntegrityService;
use App\Support\RequiredEnv;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Blade::directive('aset', fn (string $expression): string => "<?php echo e(\\App\\Support\\AssetVersion::url({$expression})); ?>");

        // Fail closed: outside the test suite the platform refuses to boot without its secrets.
        // Console commands are exempt; every secret is also required at the point of use.
        if (! $this->app->environment('testing') && ! $this->app->runningInConsole()) {
            RequiredEnv::assertPresent(RequiredEnv::PLATFORM);
            if (! $this->app->environment('local')) {
                RequiredEnv::assertPresent(RequiredEnv::NON_LOCAL);
            }
        }

        // The exam script is offered only on module pages of a class-token challenge the signed-in student takes.
        View::composer('modul.*', function ($view): void {
            $challengeId = request()->route('challengeId');
            $exam = app(ExamIntegrityService::class);
            if (! is_string($challengeId) || ! $exam->isExam($challengeId)) {
                return;
            }
            $ctx = app(AuthService::class)->getSessionFromRequest(request());
            if ($ctx === null || ($ctx['user']['role'] ?? '') !== 'mahasiswa' || ! $exam->studentInExam((string) $ctx['user']['id'], $challengeId)) {
                return;
            }
            $view->with('examMode', ['challengeId' => $challengeId, 'fullscreen' => $exam->requiresFullscreen($challengeId)]);
        });
    }
}
