<?php

namespace App\Providers;

use App\Services\DeliveryAvailability;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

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
        View::composer(['layouts.user', 'user.*', 'components.product-card'], function (ViewInstance $view): void {
            $view->with('deliveryHoliday', app(DeliveryAvailability::class)->isOnHoliday());
        });
    }
}
