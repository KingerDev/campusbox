<?php

namespace App\Services\Student;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderReport;
use App\Models\Rating;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Čo môže so svojou objednávkou spraviť študent: zrušiť, nahlásiť problém, ohodnotiť. */
class StudentOrders
{
    public function __construct(private Refunds $refunds) {}

    public function cancel(Order $order): void
    {
        if (! $order->canBeCancelledByStudent()) {
            throw ValidationException::withMessages(['order' => $order->status === OrderStatus::Preparing
                ? 'Zrušiť sa dalo do '.$order->cancelDeadline()->format('H:i').'. Podnik už jedlo pripravuje.'
                : 'Túto rezerváciu už nie je možné zrušiť.']);
        }

        DB::transaction(function () use ($order) {
            $order->update(['status' => OrderStatus::Cancelled, 'reason' => 'Zrušil študent '.now()->format('H:i').' · vrátené', 'closed_at' => now()]);
            $this->refunds->refund($order);
        });
    }

    public function report(Order $order, string $reason, ?string $note): OrderReport
    {
        // Nahlásiť sa dá prebiehajúca objednávka alebo dnes vydaná (obsah nesedel).
        $reportable = $order->status->isActive() || ($order->status === OrderStatus::Issued && $order->pickup_date->isToday());
        // Po automatickom vrátení peňazí môže študent ešte doplniť, čo sa stalo.
        $afterAutoRefund = $order->status === OrderStatus::Cancelled && $order->refunded_at !== null && str_starts_with((string) $order->reason, 'Nevydané');

        if ($order->report()->exists() || ! ($reportable || $afterAutoRefund)) {
            throw ValidationException::withMessages(['order' => 'K tejto rezervácii už hlásenie poslať nejde.']);
        }

        [$label, $instantRefund] = OrderReport::REASONS[$reason];

        return DB::transaction(function () use ($order, $reason, $note, $label, $instantRefund, $afterAutoRefund) {
            if (! $afterAutoRefund) {
                $order->update(['status' => OrderStatus::Reported, 'reason' => $label.($instantRefund ? ' · vrátené' : ' · preverujeme'), 'closed_at' => $order->closed_at ?? now()]);
                if ($instantRefund) {
                    $this->refunds->refund($order);
                }
            }

            return OrderReport::create([
                'order_id' => $order->id, 'user_id' => $order->user_id, 'reason' => $reason, 'note' => $note,
                'refunded' => $order->refunded_at !== null,
            ]);
        });
    }

    /** @param  list<string>  $tags */
    public function rate(Order $order, int $stars, array $tags): Rating
    {
        if ($order->status !== OrderStatus::Issued || $order->rating()->exists()) {
            throw ValidationException::withMessages(['order' => $order->status === OrderStatus::Issued
                ? 'Túto rezerváciu si už ohodnotil.'
                : 'Hodnotiť sa dá až po vyzdvihnutí.']);
        }

        return Rating::create(['order_id' => $order->id, 'user_id' => $order->user_id, 'business_id' => $order->business_id, 'stars' => $stars, 'tags' => $tags]);
    }
}
