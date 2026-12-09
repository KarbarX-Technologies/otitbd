<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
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
        Blade::directive('digits', fn (string $expression): string => "<?php echo e(\\App\\Support\\Numerals::localize({$expression}, app()->getLocale())); ?>");

        Gate::define('admin', fn (User $user): bool => $user->is_admin === true);
    }
}
