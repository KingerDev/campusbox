<?php

namespace Tests\Feature;

use App\Services\Payments\FakeGateway;
use App\Services\Payments\PaymentGateway;
use RuntimeException;
use Tests\TestCase;

class PaymentGatewayBindingTest extends TestCase
{
    private function resolveInProduction(): PaymentGateway
    {
        config(['campusbox.stripe.secret' => null]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->app->forgetInstance(PaymentGateway::class);

        return $this->app->make(PaymentGateway::class);
    }

    public function test_production_without_stripe_refuses_free_payments(): void
    {
        config(['campusbox.payments_fake' => false]);

        $this->expectException(RuntimeException::class);
        $this->resolveInProduction();
    }

    public function test_production_test_mode_uses_fake_gateway(): void
    {
        config(['campusbox.payments_fake' => true]);

        $this->assertInstanceOf(FakeGateway::class, $this->resolveInProduction());
    }
}
