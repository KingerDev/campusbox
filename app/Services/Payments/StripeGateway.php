<?php

namespace App\Services\Payments;

use Stripe\StripeClient;

class StripeGateway implements PaymentGateway
{
    private StripeClient $stripe;

    public function __construct(string $secret)
    {
        $this->stripe = new StripeClient($secret);
    }

    public function create(int $amount, array $metadata): array
    {
        $intent = $this->stripe->paymentIntents->create([
            'amount' => $amount,
            'currency' => 'eur',
            'automatic_payment_methods' => ['enabled' => true],
            'metadata' => $metadata,
        ]);

        return ['id' => $intent->id, 'client_secret' => $intent->client_secret];
    }

    public function isPaid(string $intentId, int $amount): bool
    {
        $intent = $this->stripe->paymentIntents->retrieve($intentId);

        return $intent->status === 'succeeded' && $intent->amount_received >= $amount && $intent->currency === 'eur';
    }

    public function refund(string $intentId): void
    {
        $this->stripe->refunds->create(['payment_intent' => $intentId]);
    }

    public function isFake(): bool
    {
        return false;
    }
}
