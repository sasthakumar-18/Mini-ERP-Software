<?php

namespace App\Providers;

use App\Models\User;
use App\Services\CurrentCompany;
use App\Support\CompanyAccess;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(CurrentCompany::class);
        $this->app->singleton(CompanyAccess::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(! app()->isProduction());

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(Str::transliterate(
                Str::lower($request->string('email')->toString()).'|'.$request->ip()
            ));
        });

        Gate::define('viewDashboard', function (User $user): bool {
            return app(CompanyAccess::class)->canSell($user);
        });

        Gate::define('viewReports', function (User $user): bool {
            return app(CompanyAccess::class)->canManageOperations($user);
        });

        View::composer('layouts.app', function ($view): void {
            $user = auth()->user();
            $currentCompany = app(CurrentCompany::class);
            $access = app(CompanyAccess::class);

            $view->with([
                'currentCompany' => $currentCompany->get(),
                'availableCompanies' => $user instanceof User
                    ? $user->activeCompanies()->get()
                    : collect(),
                'currentRole' => $access->role(),
                'canManageOperations' => $access->canManageOperations(),
                'canManageCompaniesAndUsers' => $access->isAdmin(),
                'canSell' => $access->canSell(),
            ]);
        });
    }
}
