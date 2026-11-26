<?php

namespace App\Services\Payments;

use Illuminate\Support\Str;

/**
 * Lokálny vývoj a testy: platba vždy prejde, nič sa nikam neposiela.
 * V produkcii sa nepoužije – AppServiceProvider tam bez STRIPE_SECRET odmietne naštartovať platby.
 */
class FakeGateway implements PaymentGateway
{
    /** @var list<string> */
    public array $refunded = [];

    public bool $paid = true;

    public function create(int $amount, array $metadata): array
    {
        $id = 'fake_'.Str::lower(Str::random(24));

        return ['id' => $id, 'client_secret' => $id.'_secret'];
    }

    public function isPaid(string $intentId, int $amount): bool
    {
        return $this->paid;
    }

    public function refund(string $intentId): void
    {
        $this->refunded[] = $intentId;
    }

    public function isFake(): bool
    {
        return true;
    }
}
