<?php

namespace App\Services\Payments;

interface PaymentGateway
{
    /**
     * Založí platbu na danú sumu v centoch.
     *
     * @param  array<string, string>  $metadata
     * @return array{id: string, client_secret: string}
     */
    public function create(int $amount, array $metadata): array;

    /** Platba je naozaj zaplatená na správnu sumu (overuje sa na strane brány, nie podľa klienta). */
    public function isPaid(string $intentId, int $amount): bool;

    /** Vráti celú sumu platby. */
    public function refund(string $intentId): void;

    /** Testovacia brána bez skutočných peňazí – appka podľa toho preskočí platobný formulár. */
    public function isFake(): bool;
}
