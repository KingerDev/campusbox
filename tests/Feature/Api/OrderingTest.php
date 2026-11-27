<?php

namespace Tests\Feature\Api;

use App\Models\Business;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Carbon;

class OrderingTest extends ApiTestCase
{
    public function test_offers_show_open_rescue_with_remaining_portions()
    {
        $this->student();
        $cards = collect($this->getJson('/api/v1/offers')->assertOk()->json('data'));

        // Menu (11:00–14:00) už skončilo, záchrana beží do 21:00.
        $this->assertSame(['zachrana'], $cards->pluck('kind')->all());
        $card = $cards->first();
        $this->assertSame('Bistro Pod Urpínom', $card['business']['name']);
        $this->assertSame(350, $card['price_cents']); // balíček prekvapenie
        $this->assertSame('21:00', $card['pickup_to']);
        // 4 balíčky − 3 rezervované, rizoto vypredané, polievka 5 − 3.
        $this->assertSame(1 + 0 + 2, $card['left']);
    }

    public function test_business_detail_lists_items_and_hides_unapproved_businesses()
    {
        $this->student();
        $detail = $this->getJson("/api/v1/businesses/{$this->business->id}")->assertOk()->json('data');
        $this->assertSame('Balíček prekvapenie', $detail['offers']['zachrana']['items'][0]['name']);
        $this->assertTrue($detail['offers']['zachrana']['items'][0]['surprise']);
        $this->assertSame('Veľkosť porcie', $detail['offers']['menu']['items'][0]['option_groups'][0]['q']);

        $this->business->update(['status' => 'pending']);
        $this->getJson("/api/v1/businesses/{$this->business->id}")->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/offers')->json('data'));
    }

    public function test_image_urls_are_absolute_for_the_app()
    {
        $this->student();
        $this->business->update(['cover_path' => 'businesses/1/cover.jpg', 'logo_path' => 'businesses/1/logo.png']);
        $this->business->dishes()->first()->update(['photo_path' => 'dishes/1/rizoto.jpg']);

        $card = $this->getJson('/api/v1/offers')->json('data.0.business');
        $this->assertSame(url('/storage/businesses/1/cover.jpg'), $card['cover_url']);
        $this->assertStringStartsWith('http', $card['logo_url']);

        $items = collect($this->getJson("/api/v1/businesses/{$this->business->id}")->json('data.offers'))->filter()->flatMap(fn ($o) => $o['items']);
        $this->assertTrue($items->pluck('photo_url')->filter()->isNotEmpty());
        $this->assertTrue($items->pluck('photo_url')->filter()->every(fn ($u) => str_starts_with($u, 'http')));
    }

    public function test_student_orders_and_pays_and_business_sees_it_as_new()
    {
        $user = $this->student();
        $order = $this->order([['offer_item_id' => $this->item('Balíček prekvapenie'), 'quantity' => 1], ['offer_item_id' => $this->item('Šošovicová polievka'), 'quantity' => 2]]);

        $this->assertSame('nova', $order['status']);
        $this->assertSame(350 + 2 * 120, $order['total_cents']);
        $this->assertSame((900 - 350) + 2 * (320 - 120), $order['saved_cents']);
        $this->assertTrue($order['can_cancel']);

        $db = Order::findOrFail($order['id']);
        $this->assertSame($user->id, $db->user_id);
        $this->assertSame('Gréta V.', $db->customer_name);
        $this->assertNotNull($db->payment_intent_id);

        // Porcie ubudli.
        $this->assertSame(0, collect($this->getJson('/api/v1/offers')->json('data'))->first()['left']);
    }

    public function test_menu_options_are_priced_on_server()
    {
        Carbon::setTestNow('2026-11-23 12:00:00');
        $this->student();
        $order = $this->order([['offer_item_id' => $this->item('Kurací rizoto', 'menu'), 'quantity' => 2, 'options' => [[1]]]]);

        $this->assertSame('menu', $order['kind']);
        $this->assertSame(2 * (590 + 150), $order['total_cents']);
        $this->assertSame('Veľká', $order['items'][0]['options']);
        $this->assertSame('11:00', $order['pickup_from']);
    }

    public function test_required_option_and_unknown_option_are_refused()
    {
        Carbon::setTestNow('2026-11-23 12:00:00');
        $this->student();
        $base = ['business_id' => $this->business->id, 'fulfilment' => 'pickup', 'payment_method' => 'card'];
        $rizoto = $this->item('Kurací rizoto', 'menu');

        $this->postJson('/api/v1/checkouts', $base + ['lines' => [['offer_item_id' => $rizoto, 'quantity' => 1]]])->assertUnprocessable();
        $this->postJson('/api/v1/checkouts', $base + ['lines' => [['offer_item_id' => $rizoto, 'quantity' => 1, 'options' => [[7]]]]])->assertUnprocessable();
    }

    public function test_cannot_order_more_than_left_or_mix_kinds_or_closed_offer()
    {
        $this->student();
        $base = ['business_id' => $this->business->id, 'fulfilment' => 'pickup', 'payment_method' => 'card'];

        $this->postJson('/api/v1/checkouts', $base + ['lines' => [['offer_item_id' => $this->item('Balíček prekvapenie'), 'quantity' => 2]]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
        $this->postJson('/api/v1/checkouts', $base + ['lines' => [['offer_item_id' => $this->item('Kurací rizoto'), 'quantity' => 1]]])
            ->assertUnprocessable();
        $this->postJson('/api/v1/checkouts', $base + ['lines' => [['offer_item_id' => $this->item('Šošovicová polievka', 'menu'), 'quantity' => 1]]])
            ->assertUnprocessable(); // menu už nevydávajú
    }

    public function test_item_of_another_business_cannot_be_ordered()
    {
        $this->student();
        $other = Business::create($this->business->only(['ico', 'type', 'address', 'opening_hours', 'iban', 'billing_email']) + ['name' => 'Iný podnik', 'status' => 'approved']);

        $this->postJson('/api/v1/checkouts', [
            'business_id' => $other->id, 'lines' => [['offer_item_id' => $this->item('Balíček prekvapenie'), 'quantity' => 1]],
            'fulfilment' => 'pickup', 'payment_method' => 'card',
        ])->assertUnprocessable();
    }

    public function test_delivery_adds_business_fee()
    {
        $this->student();
        $order = $this->order([['offer_item_id' => $this->item('Šošovicová polievka'), 'quantity' => 1]], [
            'fulfilment' => 'delivery', 'delivery_address' => 'Internát Tajovského, blok C, izba 312',
        ]);
        $this->assertSame(120 + 149, $order['total_cents']);
        $this->assertSame(149, $order['delivery_fee_cents']);
        $this->assertSame('Internát Tajovského, blok C, izba 312', User::where('email', 'greta@student.umb.sk')->value('delivery_address'));
    }

    public function test_complete_is_idempotent_and_unpaid_checkout_does_not_create_order()
    {
        $this->student();
        $checkout = $this->postJson('/api/v1/checkouts', ['business_id' => $this->business->id, 'lines' => [['offer_item_id' => $this->item('Šošovicová polievka'), 'quantity' => 1]], 'fulfilment' => 'pickup', 'payment_method' => 'card'])->json('data');

        $this->gateway->paid = false;
        $this->postJson("/api/v1/checkouts/{$checkout['id']}/complete")->assertUnprocessable();
        $this->gateway->paid = true;

        $first = $this->postJson("/api/v1/checkouts/{$checkout['id']}/complete")->assertSuccessful()->json('data.id');
        $second = $this->postJson("/api/v1/checkouts/{$checkout['id']}/complete")->assertSuccessful()->json('data.id');
        $this->assertSame($first, $second);
    }

    public function test_sold_out_while_paying_refunds_immediately()
    {
        $this->student();
        $checkout = $this->postJson('/api/v1/checkouts', ['business_id' => $this->business->id, 'lines' => [['offer_item_id' => $this->item('Balíček prekvapenie'), 'quantity' => 1]], 'fulfilment' => 'pickup', 'payment_method' => 'card'])->json('data');

        // Posledný balíček medzitým kúpil niekto iný.
        $this->student('iny@student.umb.sk');
        $this->order([['offer_item_id' => $this->item('Balíček prekvapenie'), 'quantity' => 1]]);

        $this->student();
        $this->postJson("/api/v1/checkouts/{$checkout['id']}/complete")->assertUnprocessable();
        $this->assertCount(1, $this->gateway->refunded);
    }

    public function test_student_cannot_touch_someone_elses_order_or_checkout()
    {
        $this->student('iny@student.umb.sk');
        $checkout = $this->postJson('/api/v1/checkouts', ['business_id' => $this->business->id, 'lines' => [['offer_item_id' => $this->item('Šošovicová polievka'), 'quantity' => 1]], 'fulfilment' => 'pickup', 'payment_method' => 'card'])->json('data');
        $order = $this->postJson("/api/v1/checkouts/{$checkout['id']}/complete")->json('data');

        $this->student();
        $this->getJson("/api/v1/orders/{$order['id']}")->assertForbidden();
        $this->postJson("/api/v1/orders/{$order['id']}/cancel")->assertForbidden();
        $this->postJson("/api/v1/orders/{$order['id']}/report", ['reason' => 'zatvorene'])->assertForbidden();
        $this->postJson("/api/v1/checkouts/{$checkout['id']}/complete")->assertForbidden();
        // Objednávky z panela (bez študenta) nie sú nikoho.
        $panelOrder = $this->business->orders()->whereNull('user_id')->firstOrFail();
        $this->getJson("/api/v1/orders/{$panelOrder->id}")->assertForbidden();
        $this->assertSame([], $this->getJson('/api/v1/orders')->json('data.active'));
    }
}
