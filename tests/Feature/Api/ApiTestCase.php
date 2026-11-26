<?php

namespace Tests\Feature\Api;

use App\Models\Business;
use App\Models\User;
use App\Services\Payments\FakeGateway;
use App\Services\Payments\PaymentGateway;
use App\Services\Student\Accounts;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected Business $business;

    protected FakeGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        // Pondelok 15:00: záchrana jedla je otvorená do 21:00, menu (11:00–14:00) už skončilo.
        Carbon::setTestNow('2026-11-23 15:00:00');
        config(['panel.two_factor_required' => false, 'campusbox.stripe.secret' => null]);
        $this->seed(DemoSeeder::class);
        $this->business = Business::firstOrFail();
        $this->gateway = app(PaymentGateway::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function student(string $email = 'greta@student.umb.sk', bool $verified = true): User
    {
        $user = User::firstOrCreate(['email' => $email], ['name' => 'Študent Testovací', 'password' => 'x']);
        if ($verified) {
            $user->forceFill(['student_verified_at' => now(), 'student_verified_until' => Accounts::semesterEnd(), 'student_method' => 'isic'])->save();
        }
        Sanctum::actingAs($user, ['student']);

        return $user;
    }

    /** ID dnešnej položky ponuky podľa názvu a typu. */
    protected function item(string $name, string $type = 'zachrana'): int
    {
        return $this->business->offerItems()->whereDate('date', today())->where('type', $type)->where('name', $name)->value('id');
    }

    /** Košík → platba → objednávka; vráti JSON objednávky. */
    protected function order(array $lines, array $extra = []): array
    {
        $checkout = $this->postJson('/api/v1/checkouts', $extra + [
            'business_id' => $this->business->id, 'lines' => $lines, 'fulfilment' => 'pickup', 'payment_method' => 'wallet',
        ])->assertCreated()->json('data');

        return $this->postJson("/api/v1/checkouts/{$checkout['id']}/complete")->assertSuccessful()->json('data');
    }
}
