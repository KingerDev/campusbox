<?php

namespace App\Services\Student;

use App\Models\Order;
use App\Services\Payments\PaymentGateway;

class Refunds
{
    public function __construct(private PaymentGateway $gateway) {}

    /** Vráti študentovi celú sumu objednávky. Opakované volanie nič nespraví. */
    public function refund(Order $order): void
    {
        if ($order->refunded_at !== null) {
            return;
        }

        // Objednávky bez platby (ukážkové dáta, staré testovacie objednávky) sa len označia.
        if ($order->payment_intent_id !== null) {
            $this->gateway->refund($order->payment_intent_id);
        }

        $order->forceFill(['refunded_amount' => $order->total, 'refunded_at' => now()])->save();
    }
}
