<?php

namespace App\Providers;

use App\Models\User;
use App\Services\ConfiguracionService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ConfiguracionService::class);
    }

    public function boot(): void
    {
        // HTTPS obligatorio en producción (la cámara del celular solo funciona en contextos seguros).
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Los permisos de la base de datos se exponen como Gates: @can('medicamentos.gestionar')
        Gate::before(function (User $user, string $ability) {
            return str_contains($ability, '.') && $user->tienePermiso($ability) ? true : null;
        });

        Paginator::defaultView('partials.paginacion');

        View::composer('*', function ($view) {
            $view->with('cfg', app(ConfiguracionService::class));
        });
    }
}
