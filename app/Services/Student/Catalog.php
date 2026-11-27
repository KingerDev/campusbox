<?php

namespace App\Services\Student;

use App\Enums\OfferType;
use App\Enums\OrderStatus;
use App\Models\Business;
use App\Models\Dish;
use App\Models\OfferItem;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\OfferBoard;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Čo vidí študent: dnešné ponuky overených podnikov, zostávajúce porcie a okno výdaja.
 * Všetky výpisy idú cez Business::visibleToStudents().
 */
class Catalog
{
    private const COLORS = ['Bistro' => '#F09A72', 'Reštaurácia' => '#EFB08A', 'Pekáreň' => '#F2C48D', 'Kaviareň' => '#D9B08C', 'Cukráreň' => '#F4A9A0', 'Pizzeria' => '#E88A5B', 'Potraviny' => '#B9D7A1'];

    /** @return Collection<int, Business> podniky aj s dnešnou aktívnou ponukou */
    public function businesses(?array $ids = null): Collection
    {
        return Business::visibleToStudents()
            ->when($ids !== null, fn (Builder $q) => $q->whereIn('id', $ids))
            ->with(['offerItems' => fn ($q) => $q->whereDate('date', today())->where('active', true)->orderBy('id'), 'offerItems.dish.section', 'dishes:id,business_id,allergens'])
            ->withAvg('ratings', 'stars')
            ->withCount('ratings')
            ->orderBy('name')
            ->get();
    }

    /**
     * Zostávajúce porcie: zverejnený počet mínus všetko, čo je v živých objednávkach.
     *
     * @param  iterable<OfferItem>  $items
     * @return array<int, int> offer_item_id => zostáva
     */
    public function remaining(iterable $items): array
    {
        $items = collect($items);
        $reserved = OrderItem::query()
            ->whereIn('offer_item_id', $items->pluck('id'))
            ->whereHas('order', fn (Builder $q) => $q->whereIn('status', OrderStatus::live()))
            ->selectRaw('offer_item_id, sum(quantity) as qty')
            ->groupBy('offer_item_id')
            ->pluck('qty', 'offer_item_id');

        return $items->mapWithKeys(fn (OfferItem $i) => [$i->id => max(0, $i->quantity - (int) ($reserved[$i->id] ?? 0))])->all();
    }

    /** @return array{from: ?string, to: string, open: bool} okno výdaja daného typu ponuky */
    public function window(Business $business, OfferType $type): array
    {
        if ($type === OfferType::Menu) {
            [$from, $to] = array_map('trim', explode('–', $business->menu_slot) + [1 => '23:59']);
        } else {
            [$from, $to] = [null, $business->rescueUntil()];
        }

        return ['from' => $from ?: null, 'to' => $to, 'open' => now()->format('H:i') < $to];
    }

    /**
     * Karty ponúk na domovskú obrazovku a mapu: jedna karta = jeden podnik a jeden typ ponuky.
     *
     * @return list<array<string, mixed>>
     */
    public function cards(User $user, ?Collection $businesses = null): array
    {
        $businesses ??= $this->businesses();
        $left = $this->remaining($businesses->flatMap->offerItems);
        $favorites = $user->favorites()->pluck('notify', 'business_id');
        $cards = [];

        foreach ($businesses as $business) {
            foreach (OfferType::cases() as $type) {
                $items = $business->offerItems->where('type', $type)->values();
                $window = $this->window($business, $type);
                if ($items->isEmpty() || ! $window['open']) {
                    continue;
                }

                // Hlavná cena karty: balíček prekvapenie, inak najlacnejšia dostupná položka.
                $available = $items->filter(fn (OfferItem $i) => $left[$i->id] > 0);
                $pool = $available->isNotEmpty() ? $available : $items;
                $head = $pool->firstWhere('item_key', 'surprise') ?? $pool->sortBy('price')->first();
                $dishes = $items->pluck('dish')->filter();

                $cards[] = [
                    'id' => $business->id.':'.$type->value,
                    'kind' => $type->value,
                    'business' => $this->business($business, $favorites),
                    'price_cents' => Money::cents($head->price),
                    'regular_cents' => Money::cents($head->regular_price),
                    'discount_pct' => (float) $head->regular_price > 0 ? (int) round((1 - $head->price / $head->regular_price) * 100) : 0,
                    'left' => $items->sum(fn (OfferItem $i) => $left[$i->id]),
                    'items_count' => $items->count(),
                    'pickup_from' => $window['from'],
                    'pickup_to' => $window['to'],
                    'vegetarian' => $dishes->contains(fn (Dish $d) => $d->vegetarian || $d->vegan),
                    'categories' => $dishes->pluck('category')->unique()->values()->all(),
                ];
            }
        }

        return $cards;
    }

    /**
     * Detail podniku s dnešnou ponukou oboch typov.
     *
     * @return array<string, mixed>
     */
    public function detail(User $user, Business $business): array
    {
        $left = $this->remaining($business->offerItems);
        $offers = [];

        foreach (OfferType::cases() as $type) {
            $items = $business->offerItems->where('type', $type);
            $window = $this->window($business, $type);
            $offers[$type->value] = $items->isEmpty() ? null : [
                'pickup_from' => $window['from'],
                'pickup_to' => $window['to'],
                'open' => $window['open'],
                'items' => $items
                    // Balíčky prvé, potom jedlá v poradí sekcií menu.
                    ->sortBy(fn (OfferItem $i) => [$i->dish_id !== null, $i->dish?->section?->position, $i->dish?->position])
                    ->map(fn (OfferItem $i) => $this->item($business, $i, $left[$i->id]))->values()->all(),
            ];
        }

        return $this->business($business, $user->favorites()->pluck('notify', 'business_id')) + [
            'description' => $business->description,
            'phone' => $business->phone,
            'pickup_instructions' => $business->pickup_instructions,
            'offers' => $offers,
        ];
    }

    /**
     * @param  Collection<int, bool>  $favorites  business_id => notify
     * @return array<string, mixed>
     */
    public function business(Business $business, Collection $favorites): array
    {
        return [
            'id' => $business->id,
            'name' => $business->name,
            'type' => $business->type,
            'address' => $business->shortAddress(),
            'latitude' => $business->latitude,
            'longitude' => $business->longitude,
            'cover_url' => self::absolute($business->coverUrl()),
            'logo_url' => self::absolute($business->logoUrl()),
            'color' => self::COLORS[$business->type] ?? '#E3C3A0',
            'rating' => $business->ratings_avg_stars !== null ? round((float) $business->ratings_avg_stars, 1) : null,
            'reviews' => (int) $business->ratings_count,
            'favorite' => $favorites->has($business->id),
            'notify' => (bool) ($favorites[$business->id] ?? false),
            'delivery' => $business->delivery_enabled
                ? ['fee_cents' => Money::cents($business->delivery_fee), 'radius' => $business->delivery_radius, 'by' => $business->delivery_by]
                : null,
        ];
    }

    /** @return array<string, mixed> */
    private function item(Business $business, OfferItem $item, int $left): array
    {
        $dish = $item->dish;

        return [
            'id' => $item->id,
            'kind' => $item->type->value,
            'surprise' => $dish === null,
            'name' => $item->name,
            'description' => $dish ? $dish->description : 'Mix toho, čo podniku dnes zostane.',
            'section' => $dish ? ($dish->section?->name ?? 'Ďalšie jedlá') : 'Balíčky',
            'price_cents' => Money::cents($item->price),
            'regular_cents' => Money::cents($item->regular_price),
            'left' => $left,
            'photo_url' => self::absolute($dish?->photoUrl()),
            'color' => $dish ? (OfferBoard::PLACEHOLDER[$dish->category] ?? '#E3C3A0') : '#F6B77E',
            'vegetarian' => (bool) ($dish?->vegetarian || $dish?->vegan),
            // Balíček prekvapenie môže obsahovať čokoľvek z menu podniku.
            'allergens' => $dish ? ($dish->allergens ?? []) : $business->dishes->pluck('allergens')->flatten()->filter()->unique()->values()->all(),
            'option_groups' => self::optionGroups($dish),
        ];
    }

    /**
     * Voľby k jedlu v tvare pre appku; ceny príplatkov v centoch.
     *
     * @return list<array{q: string, multi: bool, required: bool, max: ?int, options: list<array{n: string, price_cents: int}>}>
     */
    public static function optionGroups(?Dish $dish): array
    {
        return array_values(array_map(fn (array $g) => [
            'q' => (string) ($g['q'] ?? ''),
            'multi' => (bool) ($g['multi'] ?? false),
            'required' => (bool) ($g['req'] ?? false),
            'max' => ! empty($g['max']) ? (int) $g['max'] : null,
            'options' => array_values(array_map(fn (array $o) => ['n' => (string) ($o['n'] ?? ''), 'price_cents' => Money::cents($o['p'] ?? 0)], $g['opts'] ?? [])),
        ], $dish?->option_groups ?? []));
    }

    /** Disk vracia relatívne „/storage/…“ (stačí webu); appka potrebuje celú adresu so serverom. */
    private static function absolute(?string $path): ?string
    {
        return $path === null ? null : url($path);
    }
}
