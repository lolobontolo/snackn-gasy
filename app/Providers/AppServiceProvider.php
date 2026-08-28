<?php

namespace App\Providers;

use App\Services\Cart;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Cart::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer(['layouts.menu', 'cart._drawer'], function ($view) {
            $cart = $this->app->make(Cart::class);

            $view->with([
                'cartItems' => $cart->items(),
                'cartCount' => $cart->count(),
                'cartTotal' => $cart->total(),
            ]);
        });
    }
}
