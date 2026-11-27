<?php

namespace App\Services\Student;

use App\Enums\OfferType;
use App\Jobs\SendPush;
use App\Models\Business;
use App\Models\Order;
use App\Models\PushToken;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Push správy študentom. Správy k vlastnej objednávke chodia vždy,
 * ponuky a pripomienky len podľa nastavení v profile.
 */
class Notifier
{
    public function confirmed(Order $order): void
    {
        $this->toOrder($order, 'Podnik potvrdil rezerváciu', $order->eta
            ? ($order->isDelivery() ? 'Doručíme okolo '.$order->eta : 'Pripravené bude o '.$order->eta)
            : 'O čase výdaja ti dáme vedieť.');
    }

    /** Podnik zmenil čas prípravy – zdržanie aj skorší čas, aby študent nešiel zbytočne skoro či neskoro. */
    public function rescheduled(Order $order, ?string $previous): void
    {
        $what = $order->isDelivery() ? 'Doručíme okolo '.$order->eta : 'Pripravené bude o '.$order->eta;
        $title = match (true) {
            $previous === null => 'Podnik upresnil čas',
            $order->eta > $previous => 'Jedlo bude o chvíľu neskôr',
            default => 'Jedlo bude hotové skôr',
        };
        $this->toOrder($order, $title, $what.($previous ? ' (namiesto '.$previous.').' : '.'));
    }

    public function ready(Order $order): void
    {
        if (! $order->isDelivery()) {
            $this->toOrder($order, 'Pripravené na odovzdanie!', 'Môžeš ísť po jedlo · výdaj do '.$order->pickupTo());
        }
    }

    public function onTheWay(Order $order): void
    {
        $this->toOrder($order, 'Kuriér je na ceste k tebe', 'Priprav si QR kód '.$order->code.'.');
    }

    public function issued(Order $order): void
    {
        $this->toOrder($order, $order->isDelivery() ? 'Doručené. Ako chutilo?' : 'Vyzdvihnuté. Ako chutilo?', 'Ohodnoť '.$order->business->name.' – pomôžeš ostatným študentom.', 'rate');
    }

    public function rejected(Order $order): void
    {
        $this->toOrder($order, 'Podnik rezerváciu odmietol', 'Peniaze ti vraciame v plnej výške.');
    }

    public function expired(Order $order): void
    {
        $this->toOrder($order, 'Podnik objednávku nevydal', 'Peniaze sme ti vrátili automaticky. Nemusíš nič robiť.');
    }

    public function reminder(Order $order): void
    {
        if ($order->user?->notify_reminder) {
            $this->toOrder($order, 'O 30 minút výdaj', $order->business->name.' · '.$order->business->shortAddress().' · kód '.$order->code);
        }
    }

    /** Podnik zverejnil ponuku: obľúbeným hneď, ostatným overeným študentom najviac raz za 3 hodiny. */
    public function offerPublished(Business $business, OfferType $type): void
    {
        // Podnik ponuku počas dňa upravuje – za rovnakú ponuku neposielame správu dvakrát.
        if (! Cache::add("push:offer:{$business->id}:{$type->value}:".today()->toDateString(), true, now()->endOfDay())) {
            return;
        }

        $title = $business->name.' pridal ponuku';
        $body = $type === OfferType::Menu
            ? 'Študentské menu · výdaj '.$business->menu_slot
            : 'Záchrana jedla · vyzdvihni do '.$business->rescueUntil();
        $data = ['type' => 'offer', 'business_id' => $business->id, 'kind' => $type->value];

        $fans = User::query()
            ->where('notify_favorites', true)
            ->whereHas('favorites', fn (Builder $q) => $q->where('business_id', $business->id)->where('notify', true))
            ->pluck('id');
        $this->send($fans->all(), $title, $body, $data);

        $nearby = User::query()
            ->where('notify_nearby', true)
            ->whereDate('student_verified_until', '>=', today())
            ->whereNotIn('id', $fans)
            ->pluck('id')
            ->filter(fn (int $id) => Cache::add("push:nearby:{$id}", true, now()->addHours(3)));
        $this->send($nearby->all(), 'Nová ponuka v okolí', $business->name.' · '.$body, $data);
    }

    private function toOrder(Order $order, string $title, string $body, string $type = 'order'): void
    {
        if ($order->user_id) {
            $this->send([$order->user_id], $title, $body, ['type' => $type, 'order_id' => $order->id]);
        }
    }

    /**
     * @param  list<int>  $userIds
     * @param  array<string, mixed>  $data
     */
    private function send(array $userIds, string $title, string $body, array $data): void
    {
        $tokens = $userIds ? PushToken::whereIn('user_id', $userIds)->pluck('token')->all() : [];

        if ($tokens) {
            SendPush::dispatch($tokens, $title, $body, $data);
        }
    }
}
