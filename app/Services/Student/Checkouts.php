<?php

namespace App\Services\Student;

use App\Models\Business;
use App\Models\Checkout;
use App\Models\OfferItem;
use App\Models\Order;
use App\Models\User;
use App\Services\Payments\PaymentGateway;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Košík → platba → objednávka. Ceny, príplatky aj poplatok za doručenie sa počítajú len tu,
 * z dát podniku; od klienta berieme iba to, čo a koľko chce.
 */
class Checkouts
{
    public function __construct(private Catalog $catalog, private PaymentGateway $gateway) {}

    /**
     * @param  array{lines: list<array{offer_item_id: int, quantity: int, options?: list<list<int>>}>, fulfilment: string, delivery_address?: ?string, payment_method: string}  $data
     */
    public function create(User $user, Business $business, array $data): Checkout
    {
        $lines = collect($data['lines']);
        if ($lines->pluck('offer_item_id')->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['lines' => 'Každé jedlo môže byť v košíku len raz.']);
        }

        $items = $business->offerItems()->with('dish')
            ->whereDate('date', today())->where('active', true)
            ->whereIn('id', $lines->pluck('offer_item_id'))->get()->keyBy('id');

        if ($items->count() !== $lines->count()) {
            throw ValidationException::withMessages(['lines' => 'Niektoré jedlo už v dnešnej ponuke nie je. Obnov ponuku a skús to znova.']);
        }
        if ($items->pluck('type')->unique()->count() > 1) {
            throw ValidationException::withMessages(['lines' => 'Záchranu jedla a študentské menu objednaj zvlášť – vydávajú sa v inom čase.']);
        }

        $type = $items->first()->type;
        $window = $this->catalog->window($business, $type);
        if (! $window['open']) {
            throw ValidationException::withMessages(['lines' => 'Výdaj tejto ponuky sa dnes už skončil.']);
        }

        $delivery = $data['fulfilment'] === 'delivery';
        if ($delivery && ! $business->delivery_enabled) {
            throw ValidationException::withMessages(['fulfilment' => 'Tento podnik nedoručuje.']);
        }

        $left = $this->catalog->remaining($items);
        $payload = [];
        $amount = 0;

        foreach ($lines as $i => $line) {
            /** @var OfferItem $item */
            $item = $items[$line['offer_item_id']];
            $this->assertInStock($item, $left[$item->id], $line['quantity'], "lines.$i.quantity");

            $options = $this->options($item, $line['options'] ?? [], "lines.$i.options");
            $unit = Money::cents($item->price) + array_sum(array_column($options, 'p'));
            $amount += $unit * $line['quantity'];

            $payload[] = [
                'offer_item_id' => $item->id,
                'type' => $item->type->value,
                'name' => $item->name,
                'quantity' => $line['quantity'],
                'unit_cents' => $unit,
                'regular_cents' => Money::cents($item->regular_price) + array_sum(array_column($options, 'p')),
                'options' => $options,
            ];
        }

        $fee = $delivery ? Money::cents($business->delivery_fee) : 0;

        $checkout = new Checkout([
            'user_id' => $user->id,
            'business_id' => $business->id,
            'payment_method' => $data['payment_method'],
            'amount' => $amount + $fee,
            'payload' => [
                'lines' => $payload,
                'fulfilment' => $delivery ? 'delivery' : 'pickup',
                'delivery_address' => $delivery ? $data['delivery_address'] : null,
                'fee_cents' => $fee,
                'pickup_from' => $window['from'],
                'pickup_to' => $window['to'],
            ],
        ]);

        $intent = $this->gateway->create($checkout->amount, ['user_id' => (string) $user->id, 'business_id' => (string) $business->id]);
        $checkout->payment_intent_id = $intent['id'];
        $checkout->save();
        $checkout->client_secret = $intent['client_secret'];

        return $checkout;
    }

    /**
     * Po zaplatení: overí platbu na bráne, znova skontroluje zásoby a vytvorí objednávku.
     * Volá ho appka aj webhook; druhé volanie vráti tú istú objednávku.
     */
    public function complete(Checkout $checkout): Order
    {
        if ($checkout->order_id) {
            return $checkout->order;
        }
        if ($checkout->status !== 'pending') {
            throw ValidationException::withMessages(['checkout' => 'Táto platba už bola vrátená.']);
        }
        if (! $this->gateway->isPaid($checkout->payment_intent_id, $checkout->amount)) {
            throw ValidationException::withMessages(['checkout' => 'Platba zatiaľ neprebehla. Skús to znova.']);
        }

        $order = DB::transaction(function () use ($checkout) {
            // Zámok: appka a webhook môžu prísť naraz, objednávka musí vzniknúť len raz.
            $checkout = Checkout::whereKey($checkout->id)->lockForUpdate()->first();
            if ($checkout->order_id) {
                return $checkout->order;
            }

            $payload = $checkout->payload;
            $items = OfferItem::whereIn('id', array_column($payload['lines'], 'offer_item_id'))->lockForUpdate()->get()->keyBy('id');
            $left = $this->catalog->remaining($items);

            foreach ($payload['lines'] as $line) {
                $item = $items[$line['offer_item_id']] ?? null;
                if (! $item || ! $item->active || $left[$item->id] < $line['quantity']) {
                    return null;
                }
            }

            $business = $checkout->business;
            $order = $business->orders()->create([
                'user_id' => $checkout->user_id,
                'code' => Order::generateCode($business->id, today()->toDateString()),
                'pickup_date' => today(),
                'customer_name' => self::shortName($checkout->user->name),
                'fulfilment' => $payload['fulfilment'],
                'delivery_address' => $payload['delivery_address'],
                'status' => 'nova',
                'total' => Money::eur($checkout->amount),
                'delivery_fee' => Money::eur($payload['fee_cents']),
                'commission' => round(collect($payload['lines'])->sum(fn ($l) => $l['quantity'] * $l['unit_cents'] / 100 * $items[$l['offer_item_id']]->type->commissionRate()), 2),
                'ordered_at' => now(),
                'pickup_from' => $payload['pickup_from'],
                'pickup_to' => $payload['pickup_to'],
                'payment_method' => $checkout->payment_method,
                'payment_intent_id' => $checkout->payment_intent_id,
            ]);

            foreach ($payload['lines'] as $line) {
                $order->items()->create([
                    'offer_item_id' => $line['offer_item_id'],
                    'type' => $line['type'],
                    'name' => $line['name'],
                    'quantity' => $line['quantity'],
                    'unit_price' => Money::eur($line['unit_cents']),
                    'regular_price' => Money::eur($line['regular_cents']),
                    'commission_rate' => $items[$line['offer_item_id']]->type->commissionRate(),
                    'options' => $line['options'],
                ]);
            }

            $checkout->forceFill(['order_id' => $order->id, 'status' => 'completed'])->save();
            if ($payload['delivery_address']) {
                $checkout->user->update(['delivery_address' => $payload['delivery_address']]);
            }

            return $order;
        });

        if ($order === null) {
            // Kým študent platil, porcie si rezervoval niekto iný – peniaze vraciame hneď.
            $this->gateway->refund($checkout->payment_intent_id);
            $checkout->forceFill(['status' => 'refunded'])->save();

            throw ValidationException::withMessages(['checkout' => 'Kým si platil, ponuka sa vypredala. Peniaze ti vraciame v plnej výške.']);
        }

        return $order;
    }

    private function assertInStock(OfferItem $item, int $left, int $quantity, string $key): void
    {
        if ($left < $quantity) {
            throw ValidationException::withMessages([$key => $left === 0
                ? $item->name.' je už vypredané.'
                : $item->name.': zostáva už len '.$left.' ks.']);
        }
    }

    /**
     * Overí výber volieb oproti menu podniku a vráti ho aj s príplatkami.
     *
     * @param  list<list<int>>  $selected  pre každú skupinu indexy vybraných možností
     * @return list<array{q: string, n: string, p: int}>
     */
    private function options(OfferItem $item, array $selected, string $key): array
    {
        $groups = Catalog::optionGroups($item->dish);
        if (count($selected) > count($groups)) {
            throw ValidationException::withMessages([$key => 'Neplatný výber k jedlu '.$item->name.'.']);
        }

        $out = [];
        foreach ($groups as $g => $group) {
            $picked = array_values(array_unique($selected[$g] ?? []));
            $limit = $group['multi'] ? ($group['max'] ?? count($group['options'])) : 1;

            if (($group['required'] && $picked === []) || count($picked) > $limit) {
                throw ValidationException::withMessages([$key => $item->name.': skontroluj výber „'.$group['q'].'“.']);
            }
            foreach ($picked as $index) {
                $option = $group['options'][$index] ?? null;
                if ($option === null) {
                    throw ValidationException::withMessages([$key => 'Neplatný výber k jedlu '.$item->name.'.']);
                }
                $out[] = ['q' => $group['q'], 'n' => $option['n'], 'p' => $option['price_cents']];
            }
        }

        return $out;
    }

    /** „Gréta Veselská“ → „Gréta V.“ – podnik nevidí celé priezvisko. */
    public static function shortName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = $parts[0] ?? 'Študent';

        return count($parts) > 1 ? $first.' '.mb_strtoupper(mb_substr(end($parts), 0, 1)).'.' : $first;
    }
}
