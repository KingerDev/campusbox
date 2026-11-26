<?php

namespace App\Providers;

use App\Services\Payments\FakeGateway;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\StripeGateway;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PaymentGateway::class, function () {
            $secret = config('campusbox.stripe.secret');
            if ($secret) {
                return new StripeGateway($secret);
            }
            // Bez kľúča by v produkcii „platby“ prechádzali zadarmo – len ak to testovacia prevádzka výslovne povolí.
            if ($this->app->environment('production') && ! config('campusbox.payments_fake')) {
                throw new RuntimeException('Chýba STRIPE_SECRET – platby nie sú nastavené (pre testovaciu prevádzku nastav PAYMENTS_FAKE=true).');
            }

            return new FakeGateway;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (app()->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
