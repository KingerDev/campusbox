<?php

namespace Database\Seeders;

use App\Enums\BusinessRole;
use App\Enums\OfferType;
use App\Enums\OrderStatus;
use App\Models\Business;
use App\Models\OfferItem;
use App\Models\Order;
use App\Models\Rating;
use App\Models\User;
use App\Services\Student\Accounts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Ukážkové podniky v Banskej Bystrici (vymyslené názvy, skutočné ulice a polohy) s menu, fotkami,
 * dnešnou ponukou a hodnoteniami, aby appka pri testovaní vyzerala ako v ostrej prevádzke.
 *
 * Dá sa spúšťať opakovane: podniky a jedlá sa nezdvoja, fotky sa doplnia, ak chýbajú,
 * a dnešná ponuka sa obnoví – stačí ho spustiť každý deň, keď chceš testovať:
 *   php artisan db:seed --class=BanskaBystricaSeeder --force
 *
 * Majitelia: {kľúč}@campusbox.sk (napr. kvaskaren@campusbox.sk), študenti hodnotitelia
 * hodnotitel1–6@campusbox.sk – všetci s heslom „password“. Fotky a licencie: database/seeders/photos/CREDITS.md
 */
class BanskaBystricaSeeder extends Seeder
{
    private const PHOTOS = __DIR__.'/photos';

    /** Predpona súborov s fotkami podniku v database/seeders/photos. */
    private const PREFIX = ['kvaskaren' => 'kvas', 'fornorosso' => 'forno', 'jedalenmlynska' => 'mlyn', 'kaviarenhmla' => 'hmla', 'wokbowl' => 'wok', 'medvedik' => 'med', 'zelenalyzica' => 'zel'];

    private const WEEKDAYS = ['Pondelok', 'Utorok', 'Streda', 'Štvrtok', 'Piatok', 'Sobota', 'Nedeľa'];

    public function run(): void
    {
        $reviewers = $this->reviewers();

        foreach ($this->businesses() as $key => $data) {
            $owner = $this->user($data['owner'], "{$key}@campusbox.sk");
            $business = Business::where('name', $data['name'])->first();
            $fresh = $business === null;

            $business ??= Business::create($data['business'] + [
                'name' => $data['name'],
                'ico' => $data['ico'],
                'dic' => '20'.preg_replace('/\D/', '', $data['ico']),
                'iban' => 'SK'.str_pad((string) crc32($key), 22, '7', STR_PAD_LEFT),
                'billing_email' => "{$key}@campusbox.sk",
                'public_email' => "{$key}@campusbox.sk",
                'status' => 'approved',
                'approved_at' => now(),
                'terms_accepted_at' => now(),
                'issue_tried_at' => now(),
                'onboarding_dismissed_at' => now(),
                'is_demo' => false,
            ]);

            $business->members()->firstOrCreate(
                ['email' => $owner->email],
                ['user_id' => $owner->id, 'role' => BusinessRole::Owner, 'joined_at' => now()],
            );

            if ($fresh) {
                $this->menu($business, $data['menu']);
            }
            $this->images($business, $key);
            $this->todayOffers($business, $data['today']);

            if ($fresh) {
                $this->history($business, $reviewers, $data['rating']);
            }
        }
    }

    /** Študenti, od ktorých sú historické objednávky a hodnotenia. */
    private function reviewers(): array
    {
        $names = ['Lucia Hrončeková', 'Matej Bielik', 'Simona Krajčová', 'Adam Šebo', 'Natália Michalcová', 'Tomáš Gregor'];

        return array_map(function (string $name, int $i) {
            $user = $this->user($name, 'hodnotitel'.($i + 1).'@campusbox.sk');
            $user->forceFill([
                'student_verified_at' => $user->student_verified_at ?? now(),
                'student_verified_until' => Accounts::semesterEnd(),
                'student_method' => 'mail',
                'university' => 'Univerzita Mateja Bela',
            ])->save();

            return $user;
        }, $names, array_keys($names));
    }

    private function user(string $name, string $email): User
    {
        $user = User::firstOrNew(['email' => $email]);
        $user->forceFill(['name' => $user->name ?? $name, 'password' => 'password', 'email_verified_at' => $user->email_verified_at ?? now()])->save();

        return $user;
    }

    /** @param array<string, list<array<string, mixed>>> $menu sekcia => jedlá */
    private function menu(Business $business, array $menu): void
    {
        $position = 0;
        foreach ($menu as $sectionName => $dishes) {
            $section = $business->sections()->create(['name' => $sectionName, 'position' => $position++]);
            foreach ($dishes as $i => $dish) {
                $business->dishes()->create([
                    'menu_section_id' => $section->id,
                    'name' => $dish['name'],
                    'category' => $dish['cat'],
                    'description' => $dish['desc'],
                    'price' => $dish['price'],
                    'allergens' => $dish['allergens'] ?? [],
                    'option_groups' => $dish['options'] ?? [],
                    'vegetarian' => $dish['veg'] ?? false,
                    'vegan' => $dish['vegan'] ?? false,
                    'popular' => $dish['popular'] ?? false,
                    'photo_path' => isset($dish['photo']) ? 'seed:'.$dish['photo'] : null,
                    'position' => $i,
                ]);
            }
        }
    }

    /** Skopíruje fotky z repozitára na verejný disk (aj po novom nasadení, keď na disku chýbajú). */
    private function images(Business $business, string $key): void
    {
        $disk = Storage::disk('public');
        $copy = function (string $file, string $target) use ($disk): ?string {
            $source = self::PHOTOS.'/'.$file;
            if (! is_file($source)) {
                return null;
            }
            if (! $disk->exists($target)) {
                $disk->put($target, file_get_contents($source));
            }

            return $target;
        };

        $business->update([
            'cover_path' => $copy(self::PREFIX[$key].'_cover.jpg', "businesses/{$business->id}/seed-cover.jpg") ?? $business->cover_path,
            'logo_path' => $copy(self::PREFIX[$key].'_logo.png', "businesses/{$business->id}/seed-logo.png") ?? $business->logo_path,
        ]);

        foreach ($business->dishes as $dish) {
            // Pri prvom behu je v photo_path „seed:súbor“, potom už skutočná cesta na disku.
            $file = str_starts_with((string) $dish->photo_path, 'seed:') ? substr($dish->photo_path, 5).'.jpg'
                : (str_contains((string) $dish->photo_path, '/seed-') ? substr(basename($dish->photo_path), 5) : null);
            if ($file) {
                $dish->update(['photo_path' => $copy($file, "dishes/{$business->id}/seed-{$file}")]);
            }
        }
    }

    /**
     * Dnešná ponuka. Položky: ['surprise', ks, cena, bežná cena] alebo [názov jedla, typ, ks, cena].
     *
     * @param  list<array{0:string,1:mixed,2:mixed,3?:mixed}>  $items
     */
    private function todayOffers(Business $business, array $items): void
    {
        $dishes = $business->dishes()->get()->keyBy('name');

        foreach ($items as $item) {
            if ($item[0] === 'surprise') {
                [, $qty, $price, $regular] = $item;
                $attrs = ['type' => OfferType::Rescue, 'item_key' => 'surprise', 'dish_id' => null, 'name' => 'Balíček prekvapenie', 'regular_price' => $regular];
            } else {
                [$name, $type, $qty, $price] = $item;
                $dish = $dishes[$name] ?? null;
                if (! $dish) {
                    continue;
                }
                $attrs = ['type' => $type, 'item_key' => 'dish:'.$dish->id, 'dish_id' => $dish->id, 'name' => $dish->name, 'regular_price' => $dish->price];
            }

            // Dátum je v DB uložený aj s časom, preto hľadáme cez whereDate (updateOrCreate by ho minul).
            $existing = OfferItem::where('business_id', $business->id)->whereDate('date', today())
                ->where('type', $attrs['type'])->where('item_key', $attrs['item_key'])->first();
            $values = $attrs + ['price' => $price, 'quantity' => $qty, 'active' => true];
            $existing ? $existing->update($values) : OfferItem::create($values + ['business_id' => $business->id, 'date' => today()]);
        }
    }

    /**
     * Vydané objednávky za posledné týždne s hodnoteniami (priemer okolo $target hviezdičiek).
     *
     * @param  list<User>  $reviewers
     */
    private function history(Business $business, array $reviewers, float $target): void
    {
        $dishes = $business->dishes()->get();
        if ($dishes->isEmpty()) {
            return;
        }
        $count = random_int(9, 16);

        for ($n = 0; $n < $count; $n++) {
            $user = $reviewers[array_rand($reviewers)];
            $dish = $dishes->random();
            $date = CarbonImmutable::today()->subDays(random_int(2, 40));
            $at = $date->setTime(random_int(11, 19), random_int(0, 59));
            $type = random_int(0, 2) ? OfferType::Rescue : OfferType::Menu;
            $price = round((float) $dish->price * ($type === OfferType::Rescue ? 0.45 : 0.8), 1);

            $order = $business->orders()->create([
                'user_id' => $user->id,
                'code' => Order::generateCode($business->id, $date->toDateString()),
                'pickup_date' => $date,
                'customer_name' => explode(' ', $user->name)[0].' '.mb_substr(explode(' ', $user->name)[1] ?? '', 0, 1).'.',
                'fulfilment' => 'pickup',
                'status' => OrderStatus::Issued,
                'total' => $price,
                'commission' => round($price * $type->commissionRate(), 2),
                'payment_method' => 'card',
                'ordered_at' => $at,
                'confirmed_at' => $at->addMinutes(3),
                'issued_at' => $at->addMinutes(35),
                'closed_at' => $at->addMinutes(35),
            ]);
            $order->items()->create([
                'type' => $type->value, 'name' => $dish->name, 'quantity' => 1,
                'unit_price' => $price, 'regular_price' => $dish->price, 'commission_rate' => $type->commissionRate(),
            ]);

            $stars = max(3, min(5, (int) round($target + (random_int(-10, 10) / 10))));
            $tags = $stars >= 4 ? collect(['Chutné', 'Veľa jedla', 'Rýchly výdaj', 'Milá obsluha'])->random(random_int(1, 2))->values()->all() : ['Malá porcia'];
            Rating::create(['order_id' => $order->id, 'user_id' => $user->id, 'business_id' => $business->id, 'stars' => $stars, 'tags' => $tags]);
        }
    }

    /** @return list<array{0:string,1:string,2:string,3:bool}> */
    private static function hours(string $weekFrom, string $weekTo, ?array $sat, ?array $sun, ?string $friTo = null): array
    {
        return array_map(fn (string $day, int $i) => match (true) {
            $i < 4 => [$day, $weekFrom, $weekTo, false],
            $i === 4 => [$day, $weekFrom, $friTo ?? $weekTo, false],
            $i === 5 => $sat ? [$day, $sat[0], $sat[1], false] : [$day, '', '', true],
            default => $sun ? [$day, $sun[0], $sun[1], false] : [$day, '', '', true],
        }, self::WEEKDAYS, array_keys(self::WEEKDAYS));
    }

    private static function size(string $big): array
    {
        return [['q' => 'Veľkosť', 'multi' => false, 'req' => true, 'max' => null, 'opts' => [['n' => 'Normálna', 'p' => ''], ['n' => 'Veľká', 'p' => $big]]]];
    }

    /** @return array<string, array<string, mixed>> */
    private function businesses(): array
    {
        $rescue = OfferType::Rescue;
        $menu = OfferType::Menu;

        return [
            'kvaskaren' => [
                'name' => 'Kváskáreň Na Dolnej', 'ico' => '53 871 204', 'owner' => 'Michaela Kováčiková', 'rating' => 4.8,
                'business' => [
                    'type' => 'Pekáreň', 'address' => 'Dolná 12, 974 01 Banská Bystrica', 'latitude' => 48.7343164, 'longitude' => 19.1432179,
                    'description' => 'Kváskový chlieb a maslové pečivo pečené každé ráno priamo na Dolnej. Čo večer zostane, nájdeš v balíčku.',
                    'pickup_instructions' => 'Pri pokladni povedz kód objednávky, balíček máme odložený za pultom.',
                    'phone' => '+421 948 215 703', 'instagram' => '@kvaskaren.nadolnej',
                    'opening_hours' => self::hours('07:00', '18:00', ['08:00', '13:00'], null),
                    'delivery_enabled' => false, 'surprise_value' => 9, 'menu_slot' => '07:00–11:00',
                ],
                'menu' => [
                    'Chlieb' => [
                        ['name' => 'Kváskový pšenično-ražný chlieb', 'cat' => 'Pečivo', 'desc' => '48 hodín kysnutý, chrumkavá kôrka, 750 g', 'price' => 4.2, 'allergens' => ['lepok'], 'veg' => true, 'vegan' => true, 'popular' => true, 'photo' => 'kvas_chlieb'],
                    ],
                    'Sladké pečivo' => [
                        ['name' => 'Maslový croissant', 'cat' => 'Pečivo', 'desc' => 'Francúzske lístkové cesto s 30 % masla', 'price' => 1.9, 'allergens' => ['lepok', 'mlieko', 'vajcia'], 'veg' => true, 'photo' => 'kvas_croissant'],
                        ['name' => 'Škoricový slimák', 'cat' => 'Dezert', 'desc' => 'Kysnuté cesto, škorica, trstinový cukor', 'price' => 2.3, 'allergens' => ['lepok', 'mlieko', 'vajcia'], 'veg' => true, 'popular' => true, 'photo' => 'kvas_slimak'],
                        ['name' => 'Makové buchty', 'cat' => 'Dezert', 'desc' => '2 ks, plnené lekvárom, posypané makom', 'price' => 2.6, 'allergens' => ['lepok', 'mlieko', 'vajcia'], 'veg' => true, 'photo' => 'kvas_buchty'],
                    ],
                    'Na cestu' => [
                        ['name' => 'Bageta so šunkou a ementálom', 'cat' => 'Sendvič', 'desc' => 'Kvásková bageta, šunka od výsekára, maslo, ementál', 'price' => 4.9, 'allergens' => ['lepok', 'mlieko'], 'photo' => 'kvas_sendvic'],
                        ['name' => 'Oškvarkový pagáč', 'cat' => 'Pečivo', 'desc' => 'Podľa receptu starej mamy, 2 ks', 'price' => 1.8, 'allergens' => ['lepok', 'mlieko', 'vajcia']],
                    ],
                ],
                'today' => [['surprise', 6, 3.49, 9], ['Kváskový pšenično-ražný chlieb', $rescue, 3, 1.9], ['Maslový croissant', $rescue, 8, 0.8], ['Bageta so šunkou a ementálom', $menu, 12, 3.9]],
            ],

            'fornorosso' => [
                'name' => 'Pizzeria Forno Rosso', 'ico' => '52 640 118', 'owner' => 'Lukáš Ferenčík', 'rating' => 4.6,
                'business' => [
                    'type' => 'Pizzeria', 'address' => 'Horná 26, 974 01 Banská Bystrica', 'latitude' => 48.7372964, 'longitude' => 19.1498127,
                    'description' => 'Neapolská pizza z pece na drevo, cesto kysne 72 hodín. Študentské menu každý pracovný deň.',
                    'pickup_instructions' => 'Vyzdvihnutie pri bare vpravo od vchodu.',
                    'phone' => '+421 905 331 482', 'web' => 'fornorosso.sk', 'instagram' => '@fornorosso.bb',
                    'opening_hours' => self::hours('11:00', '22:00', ['12:00', '23:00'], ['12:00', '21:00'], '23:00'),
                    'delivery_enabled' => true, 'delivery_fee' => 1.99, 'delivery_radius' => '3 km', 'surprise_value' => 12,
                ],
                'menu' => [
                    'Pizza' => [
                        ['name' => 'Margherita', 'cat' => 'Pizza', 'desc' => 'San Marzano, fior di latte, bazalka, 32 cm', 'price' => 8.5, 'allergens' => ['lepok', 'mlieko'], 'veg' => true, 'popular' => true, 'photo' => 'forno_margherita', 'options' => self::size('2,50')],
                        ['name' => 'Diavola', 'cat' => 'Pizza', 'desc' => 'Pikantné salámové, mozzarella, chilli olej', 'price' => 9.9, 'allergens' => ['lepok', 'mlieko'], 'popular' => true, 'photo' => 'forno_diavola', 'options' => self::size('2,50')],
                        ['name' => 'Quattro formaggi', 'cat' => 'Pizza', 'desc' => 'Mozzarella, gorgonzola, parmezán, údený syr', 'price' => 10.5, 'allergens' => ['lepok', 'mlieko'], 'veg' => true, 'photo' => 'forno_formaggi', 'options' => self::size('2,50')],
                        ['name' => 'Prosciutto e funghi', 'cat' => 'Pizza', 'desc' => 'Šunka, šampiňóny, mozzarella', 'price' => 9.7, 'allergens' => ['lepok', 'mlieko'], 'photo' => 'forno_funghi', 'options' => self::size('2,50')],
                    ],
                    'Predjedlá a dezerty' => [
                        ['name' => 'Caprese', 'cat' => 'Šalát', 'desc' => 'Paradajky, mozzarella, bazalka, olivový olej', 'price' => 6.9, 'allergens' => ['mlieko'], 'veg' => true, 'photo' => 'forno_caprese'],
                        ['name' => 'Tiramisu', 'cat' => 'Dezert', 'desc' => 'Domáce, s mascarpone a espressom', 'price' => 4.9, 'allergens' => ['lepok', 'mlieko', 'vajcia'], 'veg' => true, 'photo' => 'forno_tiramisu'],
                    ],
                ],
                'today' => [['surprise', 4, 4.99, 12], ['Margherita', $rescue, 3, 4.2], ['Tiramisu', $rescue, 4, 2.2], ['Margherita', $menu, 25, 6.5], ['Diavola', $menu, 20, 7.5]],
            ],

            'jedalenmlynska' => [
                'name' => 'Jedáleň Mlynská', 'ico' => '51 276 935', 'owner' => 'Ján Baláž', 'rating' => 4.5,
                'business' => [
                    'type' => 'Reštaurácia', 'address' => 'Kuzmányho 3, 974 01 Banská Bystrica', 'latitude' => 48.7328531, 'longitude' => 19.1442557,
                    'description' => 'Poctivá slovenská kuchyňa ako od mamy. Denné menu s polievkou za študentskú cenu.',
                    'pickup_instructions' => 'Výdaj pri okienku vedľa pokladne, jedlo balíme do recyklovateľných krabičiek.',
                    'phone' => '+421 48 412 30 55', 'facebook' => 'facebook.com/jedalenmlynska',
                    'opening_hours' => self::hours('10:30', '20:00', ['11:00', '15:00'], null),
                    'delivery_enabled' => true, 'delivery_fee' => 1.49, 'surprise_value' => 10, 'menu_slot' => '11:00–14:30',
                ],
                'menu' => [
                    'Polievky' => [
                        ['name' => 'Kapustnica s klobásou', 'cat' => 'Polievka', 'desc' => 'Kyslá kapusta, sušené huby, domáca klobása, 0,4 l', 'price' => 3.5, 'allergens' => ['zeler'], 'popular' => true, 'photo' => 'mlyn_kapustnica'],
                        ['name' => 'Cesnaková polievka so syrom', 'cat' => 'Polievka', 'desc' => 'S opečenými krutónmi, 0,4 l', 'price' => 2.9, 'allergens' => ['lepok', 'mlieko'], 'veg' => true, 'photo' => 'mlyn_cesnakova'],
                    ],
                    'Hlavné jedlá' => [
                        ['name' => 'Bryndzové halušky so slaninou', 'cat' => 'Teplé jedlo', 'desc' => 'Pravá ovčia bryndza, opečená slanina, pažítka, 350 g', 'price' => 7.9, 'allergens' => ['lepok', 'mlieko', 'vajcia'], 'popular' => true, 'photo' => 'mlyn_halusky'],
                        ['name' => 'Vyprážaný bravčový rezeň', 'cat' => 'Teplé jedlo', 'desc' => '150 g mäsa, hranolky, citrón', 'price' => 8.9, 'allergens' => ['lepok', 'vajcia'], 'photo' => 'mlyn_rezen',
                            'options' => [['q' => 'Príloha', 'multi' => false, 'req' => true, 'max' => null, 'opts' => [['n' => 'Hranolky', 'p' => ''], ['n' => 'Zemiakový šalát', 'p' => ''], ['n' => 'Varené zemiaky', 'p' => '']]]]],
                        ['name' => 'Pečené bravčové s knedľou', 'cat' => 'Teplé jedlo', 'desc' => 'Šťava z výpečku, kysnutá knedľa, dusená kapusta', 'price' => 8.5, 'allergens' => ['lepok', 'vajcia', 'zeler'], 'photo' => 'mlyn_pecene'],
                        ['name' => 'Šalát s balkánskym syrom', 'cat' => 'Šalát', 'desc' => 'Ľadový šalát, paradajky, uhorka, paprika, syr', 'price' => 5.9, 'allergens' => ['mlieko'], 'veg' => true, 'photo' => 'mlyn_salat'],
                    ],
                ],
                'today' => [['surprise', 5, 3.99, 10], ['Bryndzové halušky so slaninou', $rescue, 4, 3.5], ['Kapustnica s klobásou', $rescue, 6, 1.5], ['Bryndzové halušky so slaninou', $menu, 30, 5.9], ['Pečené bravčové s knedľou', $menu, 25, 6.2], ['Cesnaková polievka so syrom', $menu, 40, 1.9]],
            ],

            'kaviarenhmla' => [
                'name' => 'Kaviareň Hmla', 'ico' => '54 019 662', 'owner' => 'Petra Lichancová', 'rating' => 4.9,
                'business' => [
                    'type' => 'Kaviareň', 'address' => 'Námestie SNP 10, 974 01 Banská Bystrica', 'latitude' => 48.7345347, 'longitude' => 19.1444353,
                    'description' => 'Výberová káva z lokálnej pražiarne, raňajky celý deň a koláče pečené u nás. Na námestí, s výhľadom na hodinovú vežu.',
                    'pickup_instructions' => 'Pri bare ukáž kód, kávu ti urobíme čerstvú.',
                    'phone' => '+421 917 640 228', 'instagram' => '@kaviaren.hmla',
                    'opening_hours' => self::hours('07:30', '20:00', ['09:00', '20:00'], ['10:00', '18:00']),
                    'delivery_enabled' => false, 'surprise_value' => 8, 'menu_slot' => '08:00–12:00',
                ],
                'menu' => [
                    'Raňajky' => [
                        ['name' => 'Avokádový toast s vajíčkom', 'cat' => 'Sendvič', 'desc' => 'Kváskový chlieb, avokádo, vajíčko natvrdo, semienka', 'price' => 6.9, 'allergens' => ['lepok', 'vajcia', 'sezam'], 'veg' => true, 'popular' => true, 'photo' => 'hmla_avocado'],
                        ['name' => 'Granola s jogurtom a ovocím', 'cat' => 'Dezert', 'desc' => 'Domáca granola, grécky jogurt, sezónne ovocie', 'price' => 4.9, 'allergens' => ['lepok', 'mlieko', 'orechy'], 'veg' => true, 'photo' => 'hmla_granola'],
                    ],
                    'Koláče' => [
                        ['name' => 'New York cheesecake', 'cat' => 'Dezert', 'desc' => 'Pečený, s maslovým korpusom', 'price' => 3.9, 'allergens' => ['lepok', 'mlieko', 'vajcia'], 'veg' => true, 'popular' => true, 'photo' => 'hmla_cheesecake'],
                        ['name' => 'Mrkvový koláč', 'cat' => 'Dezert', 'desc' => 'S vlašskými orechmi a krémom z čerstvého syra', 'price' => 3.6, 'allergens' => ['lepok', 'mlieko', 'vajcia', 'orechy'], 'veg' => true, 'photo' => 'hmla_mrkvovy'],
                        ['name' => 'Banánový chlebík', 'cat' => 'Dezert', 'desc' => 'Vláčny, bez rafinovaného cukru', 'price' => 2.9, 'allergens' => ['lepok', 'vajcia'], 'veg' => true, 'photo' => 'hmla_banana'],
                    ],
                    'Káva' => [
                        ['name' => 'Flat white', 'cat' => 'Nápoj', 'desc' => 'Dvojité espresso, napenené mlieko', 'price' => 3.4, 'allergens' => ['mlieko'], 'veg' => true, 'photo' => 'hmla_flatwhite',
                            'options' => [['q' => 'Mlieko', 'multi' => false, 'req' => true, 'max' => null, 'opts' => [['n' => 'Kravské', 'p' => ''], ['n' => 'Ovsené', 'p' => '0,40']]]]],
                    ],
                ],
                'today' => [['surprise', 5, 2.99, 8], ['New York cheesecake', $rescue, 3, 1.7], ['Banánový chlebík', $rescue, 4, 1.2], ['Avokádový toast s vajíčkom', $menu, 15, 5.2], ['Flat white', $menu, 40, 2.5]],
            ],

            'wokbowl' => [
                'name' => 'Wok & Bowl', 'ico' => '53 448 790', 'owner' => 'Minh Nguyen', 'rating' => 4.4,
                'business' => [
                    'type' => 'Bistro', 'address' => 'Tajovského 51, 974 01 Banská Bystrica', 'latitude' => 48.7405318, 'longitude' => 19.1220274,
                    'description' => 'Ázijské bistro pri internátoch na Tajovského. Wok, ramen a bowls hotové do 10 minút.',
                    'pickup_instructions' => 'Výdajné okienko pri vchode, ukáž kód z appky.',
                    'phone' => '+421 944 806 117', 'instagram' => '@wokandbowl.bb',
                    'opening_hours' => self::hours('10:30', '21:00', ['11:00', '21:00'], ['12:00', '20:00']),
                    'delivery_enabled' => true, 'delivery_fee' => 0.99, 'delivery_radius' => '2 km', 'delivery_by' => 'Vlastný kuriér', 'surprise_value' => 11,
                ],
                'menu' => [
                    'Wok' => [
                        ['name' => 'Pad thai s kuracím mäsom', 'cat' => 'Teplé jedlo', 'desc' => 'Ryžové rezance, vajíčko, klíčky, arašidy, limetka', 'price' => 8.9, 'allergens' => ['vajcia', 'arašidy', 'sója', 'ryby'], 'popular' => true, 'photo' => 'wok_padthai'],
                        ['name' => 'Kurací teriyaki bowl', 'cat' => 'Teplé jedlo', 'desc' => 'Jazmínová ryža, teriyaki omáčka, brokolica, mrkva', 'price' => 8.5, 'allergens' => ['sója', 'sezam'], 'popular' => true, 'photo' => 'wok_teriyaki'],
                        ['name' => 'Tofu bowl so zeleninou', 'cat' => 'Teplé jedlo', 'desc' => 'Pečené tofu, quinoa, edamame, uhorka, sezamový dresing', 'price' => 7.9, 'allergens' => ['sója', 'sezam'], 'veg' => true, 'vegan' => true, 'photo' => 'wok_tofu'],
                    ],
                    'Polievky' => [
                        ['name' => 'Shoyu ramen', 'cat' => 'Polievka', 'desc' => 'Kurací vývar, pšeničné rezance, bravčový bok, vajíčko', 'price' => 9.5, 'allergens' => ['lepok', 'vajcia', 'sója'], 'photo' => 'wok_ramen'],
                        ['name' => 'Miso polievka', 'cat' => 'Polievka', 'desc' => 'Tofu, riasy wakame, jarná cibuľka', 'price' => 3.2, 'allergens' => ['sója'], 'veg' => true, 'vegan' => true, 'photo' => 'wok_miso'],
                    ],
                    'Predjedlá' => [
                        ['name' => 'Jarné závitky', 'cat' => 'Teplé jedlo', 'desc' => '4 ks, so zeleninou a sladkou chilli omáčkou', 'price' => 4.5, 'allergens' => ['lepok', 'sója'], 'veg' => true, 'vegan' => true, 'photo' => 'wok_zavitky'],
                    ],
                ],
                'today' => [['surprise', 6, 4.49, 11], ['Kurací teriyaki bowl', $rescue, 4, 3.9], ['Jarné závitky', $rescue, 5, 1.9], ['Pad thai s kuracím mäsom', $menu, 25, 6.9], ['Tofu bowl so zeleninou', $menu, 15, 5.9]],
            ],

            'medvedik' => [
                'name' => 'Cukráreň U Medvedíka', 'ico' => '50 912 377', 'owner' => 'Alžbeta Medvecká', 'rating' => 4.7,
                'business' => [
                    'type' => 'Cukráreň', 'address' => 'Lazovná 8, 974 01 Banská Bystrica', 'latitude' => 48.7370928, 'longitude' => 19.1443208,
                    'description' => 'Rodinná cukráreň na Lazovnej od roku 1998. Medovník, krémeše a ovocné košíčky podľa vlastných receptov.',
                    'pickup_instructions' => 'Zákusky balíme do krabičky, vyzdvihni pri vitríne.',
                    'phone' => '+421 48 415 22 81', 'facebook' => 'facebook.com/cukrarenumedvedika',
                    'opening_hours' => self::hours('09:00', '18:30', ['09:00', '18:00'], ['13:00', '18:00']),
                    'delivery_enabled' => false, 'surprise_value' => 9,
                ],
                'menu' => [
                    'Zákusky' => [
                        ['name' => 'Medovník', 'cat' => 'Dezert', 'desc' => 'Medové pláty, krém z karamelizovaného mlieka', 'price' => 3.4, 'allergens' => ['lepok', 'mlieko', 'vajcia', 'orechy'], 'veg' => true, 'popular' => true, 'photo' => 'med_medovnik'],
                        ['name' => 'Krémeš', 'cat' => 'Dezert', 'desc' => 'Lístkové cesto, vanilkový krém, šľahačka', 'price' => 2.9, 'allergens' => ['lepok', 'mlieko', 'vajcia'], 'veg' => true, 'popular' => true, 'photo' => 'med_kremes'],
                        ['name' => 'Profiterolky s čokoládou', 'cat' => 'Dezert', 'desc' => '3 ks, vanilkový krém, horká čokoláda, mandle', 'price' => 3.6, 'allergens' => ['lepok', 'mlieko', 'vajcia', 'orechy'], 'veg' => true, 'photo' => 'med_profiterolky'],
                        ['name' => 'Ovocná tartaleta', 'cat' => 'Dezert', 'desc' => 'Linecké cesto, vanilkový krém, čerstvé ovocie', 'price' => 3.8, 'allergens' => ['lepok', 'mlieko', 'vajcia'], 'veg' => true, 'photo' => 'med_tartaleta'],
                        ['name' => 'Orechový závin', 'cat' => 'Pečivo', 'desc' => 'Kysnuté cesto, vlašské orechy, 2 plátky', 'price' => 2.4, 'allergens' => ['lepok', 'mlieko', 'vajcia', 'orechy'], 'veg' => true, 'photo' => 'med_orechovnik'],
                    ],
                    'Nápoje' => [
                        ['name' => 'Domáca limonáda', 'cat' => 'Nápoj', 'desc' => 'Citrón, pomaranč, mäta, 0,4 l', 'price' => 2.9, 'veg' => true, 'vegan' => true, 'photo' => 'med_limonada'],
                    ],
                ],
                'today' => [['surprise', 4, 3.49, 9], ['Krémeš', $rescue, 5, 1.2], ['Medovník', $rescue, 3, 1.5], ['Ovocná tartaleta', $rescue, 2, 1.7]],
            ],

            'zelenalyzica' => [
                'name' => 'Zelená Lyžica', 'ico' => '55 103 489', 'owner' => 'Dominika Šuleková', 'rating' => 4.6,
                'business' => [
                    'type' => 'Bistro', 'address' => 'Kapitulská 14, 974 01 Banská Bystrica', 'latitude' => 48.7345522, 'longitude' => 19.1478524,
                    'description' => 'Rastlinné bistro pod Kapitulskou. Každý deň iné kari, polievka a bowl – všetko vegánske.',
                    'pickup_instructions' => 'Vyzdvihnutie pri pulte, priveď si vlastnú krabičku a dostaneš polievku navyše.',
                    'phone' => '+421 915 778 346', 'instagram' => '@zelenalyzica',
                    'opening_hours' => self::hours('11:00', '19:00', null, null),
                    'delivery_enabled' => true, 'delivery_fee' => 1.49, 'surprise_value' => 9, 'menu_slot' => '11:00–14:00',
                ],
                'menu' => [
                    'Denné menu' => [
                        ['name' => 'Cícerové kari s ryžou', 'cat' => 'Teplé jedlo', 'desc' => 'Kokosové mlieko, špenát, basmati ryža', 'price' => 7.5, 'allergens' => [], 'veg' => true, 'vegan' => true, 'popular' => true, 'photo' => 'zel_kari'],
                        ['name' => 'Buddha bowl', 'cat' => 'Šalát', 'desc' => 'Pečený cícer, avokádo, paprika, mrkva, tahini', 'price' => 7.9, 'allergens' => ['sezam'], 'veg' => true, 'vegan' => true, 'popular' => true, 'photo' => 'zel_buddha'],
                        ['name' => 'Cviklová polievka', 'cat' => 'Polievka', 'desc' => 'Cvikla, mrkva, kôpor, kokosová smotana, 0,4 l', 'price' => 3.2, 'allergens' => ['zeler'], 'veg' => true, 'vegan' => true, 'photo' => 'zel_cvikla'],
                        ['name' => 'Hummus wrap', 'cat' => 'Sendvič', 'desc' => 'Celozrnná tortilla, hummus, falafel, zelenina', 'price' => 5.9, 'allergens' => ['lepok', 'sezam'], 'veg' => true, 'vegan' => true],
                    ],
                    'Sladké' => [
                        ['name' => 'Vegánske brownie', 'cat' => 'Dezert', 'desc' => 'Horká čokoláda, vlašské orechy', 'price' => 2.9, 'allergens' => ['lepok', 'orechy', 'sója'], 'veg' => true, 'vegan' => true, 'photo' => 'zel_brownie'],
                    ],
                ],
                'today' => [['surprise', 5, 3.49, 9], ['Cícerové kari s ryžou', $rescue, 4, 3.2], ['Vegánske brownie', $rescue, 4, 1.2], ['Cícerové kari s ryžou', $menu, 20, 5.5], ['Buddha bowl', $menu, 15, 5.9], ['Cviklová polievka', $menu, 25, 1.9]],
            ],
        ];
    }
}
