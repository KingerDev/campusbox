<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Student\Notifier;
use App\Services\Student\Refunds;
use Illuminate\Console\Command;

/**
 * Objednávka nevydaná do 15 min po konci okna výdaja sa zruší a peniaze sa vrátia.
 */
class ExpireOrders extends Command
{
    protected $signature = 'campusbox:expire-orders';

    protected $description = 'Zruší objednávky, ktoré neboli vydané do 15 minút po konci výdaja';

    public function handle(Refunds $refunds, Notifier $notifier): int
    {
        $expired = 0;

        Order::with(['business', 'items', 'user'])
            ->whereIn('status', [OrderStatus::New, OrderStatus::Preparing, OrderStatus::Ready])
            ->whereDate('pickup_date', '<=', today())
            ->each(function (Order $order) use (&$expired, $refunds, $notifier) {
                if (now()->greaterThan($order->autoRefundAt())) {
                    $order->update(['status' => OrderStatus::Cancelled, 'reason' => 'Nevydané · vrátené automaticky', 'closed_at' => now()]);
                    $refunds->refund($order);
                    $notifier->expired($order);
                    $expired++;
                }
            });

        $this->info("Zrušených objednávok: {$expired}");

        return self::SUCCESS;
    }
}
