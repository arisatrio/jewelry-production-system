<?php

namespace App\Providers;

use App\Repositories\SecondConnectionSchema;
use App\Repositories\SpkCompletionRepository;
use App\Repositories\SpkProcessDateRepository;
use App\Repositories\SpkReadRepository;
use App\Repositories\ThirdConnectionSchema;
use App\Support\SpkProcessSlaResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(SecondConnectionSchema::class);
        $this->app->scoped(ThirdConnectionSchema::class);
        $this->app->scoped(SpkReadRepository::class);
        $this->app->scoped(SpkCompletionRepository::class);
        $this->app->scoped(SpkProcessDateRepository::class);
        $this->app->scoped(SpkProcessSlaResolver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
