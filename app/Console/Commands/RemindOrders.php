<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Student\Notifier;
use Illuminate\Console\Command;

/** Pripomienka 30 minút pred výdajom osobného odberu (podľa nastavenia študenta). */
class RemindOrders extends Command
{
    protected $signature = 'campusbox:remind-orders';

    protected $description = 'Pošle študentom pripomienku 30 minút pred výdajom';

    public function handle(Notifier $notifier): int
    {
        $sent = 0;

        Order::with(['business', 'items', 'user'])
            ->whereNotNull('user_id')->whereNull('reminded_at')
            ->where('fulfilment', 'pickup')
            ->whereIn('status', [OrderStatus::Preparing, OrderStatus::Ready])
            ->whereDate('pickup_date', today())
            ->each(function (Order $order) use ($notifier, &$sent) {
                $at = $order->pickupAt();
                if (now()->between($at->subMinutes(35), $at)) {
                    $notifier->reminder($order);
                    $order->forceFill(['reminded_at' => now()])->save();
                    $sent++;
                }
            });

        $this->info("Odoslaných pripomienok: {$sent}");

        return self::SUCCESS;
    }
}
