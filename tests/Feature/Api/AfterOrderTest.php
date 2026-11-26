<?php

namespace Tests\Feature\Api;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

class AfterOrderTest extends ApiTestCase
{
    private function placed(): Order
    {
        $this->student();
        $id = $this->order([['offer_item_id' => $this->item('Šošovicová polievka'), 'quantity' => 1]])['id'];

        return Order::findOrFail($id);
    }

    private function asOwner(): static
    {
        return $this->actingAs(User::where('email', 'peter@podurpinom.sk')->firstOrFail(), 'web');
    }

    public function test_cancel_before_confirmation_refunds()
    {
        $order = $this->placed();
        $this->postJson("/api/v1/orders/{$order->id}/cancel")->assertOk()
            ->assertJsonPath('data.status', 'zrus')->assertJsonPath('data.refunded_cents', 120);
        $this->assertSame([$order->payment_intent_id], $this->gateway->refunded);
    }

    public function test_cancel_after_confirmation_only_until_30_minutes_before_pickup()
    {
        $order = $this->placed();
        $this->asOwner()->post("/panel/objednavky/{$order->id}/potvrdit", ['eta' => '16:00']);
        $this->assertSame(OrderStatus::Preparing, $order->fresh()->status);

        Carbon::setTestNow('2026-11-23 15:40:00');
        $this->student();
        $this->postJson("/api/v1/orders/{$order->id}/cancel")->assertUnprocessable();
        $this->assertSame([], $this->gateway->refunded);
    }

    public function test_business_rejection_refunds_student()
    {
        $order = $this->placed();
        $this->asOwner()->post("/panel/objednavky/{$order->id}/odmietnut", ['reason' => 'Vypredané']);
        $this->assertSame(OrderStatus::Rejected, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->refunded_at);
    }

    public function test_report_closed_business_refunds_instantly_and_content_issue_waits()
    {
        $order = $this->placed();
        $this->postJson("/api/v1/orders/{$order->id}/report", ['reason' => 'zatvorene'])->assertOk()
            ->assertJsonPath('data.status', 'nahl')->assertJsonPath('data.refunded_cents', 120)->assertJsonPath('data.can_report', false);
        $this->postJson("/api/v1/orders/{$order->id}/report", ['reason' => 'ine'])->assertUnprocessable();

        $second = Order::findOrFail($this->order([['offer_item_id' => $this->item('Šošovicová polievka'), 'quantity' => 1]])['id']);
        $this->postJson("/api/v1/orders/{$second->id}/report", ['reason' => 'obsah', 'note' => 'Bola studená'])->assertOk()
            ->assertJsonPath('data.refunded_cents', null);
    }

    public function test_rating_only_after_issue_and_once()
    {
        $order = $this->placed();
        $this->postJson("/api/v1/orders/{$order->id}/rating", ['stars' => 5, 'tags' => ['Chutné']])->assertUnprocessable();

        $order->update(['status' => OrderStatus::Issued, 'issued_at' => now()]);
        $this->postJson("/api/v1/orders/{$order->id}/rating", ['stars' => 5, 'tags' => ['Chutné', 'Rýchly výdaj']])->assertOk()->assertJsonPath('data.rating', 5);
        $this->postJson("/api/v1/orders/{$order->id}/rating", ['stars' => 4, 'tags' => []])->assertUnprocessable();
        $this->postJson("/api/v1/orders/{$order->id}/rating", ['stars' => 4, 'tags' => ['Hack']])->assertUnprocessable();

        $this->assertEquals(5, $this->getJson("/api/v1/businesses/{$this->business->id}")->json('data.rating'));
    }

    public function test_unissued_order_is_refunded_automatically()
    {
        $order = $this->placed();
        Carbon::setTestNow('2026-11-23 21:16:00');
        Artisan::call('campusbox:expire-orders');

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->refunded_at);
        $this->assertContains($order->payment_intent_id, $this->gateway->refunded);
    }

    public function test_profile_impact_and_favorites()
    {
        $order = $this->placed();
        $order->update(['status' => OrderStatus::Issued]);

        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('meta.impact.meals', 1)->assertJsonPath('meta.impact.saved_cents', 200);

        $this->putJson("/api/v1/businesses/{$this->business->id}/favorite")->assertOk()->assertJsonPath('data.notify', true);
        $this->putJson("/api/v1/businesses/{$this->business->id}/favorite", ['notify' => false])->assertJsonPath('data.notify', false);
        $this->assertSame('Bistro Pod Urpínom', $this->getJson('/api/v1/favorites')->json('data.0.business.name'));
        $this->deleteJson("/api/v1/businesses/{$this->business->id}/favorite")->assertOk();
        $this->assertSame([], $this->getJson('/api/v1/favorites')->json('data'));
    }

    public function test_orders_list_splits_active_and_history()
    {
        $this->placed();
        $res = $this->getJson('/api/v1/orders')->assertOk();
        $this->assertCount(1, $res->json('data.active'));
        $this->assertSame([], $res->json('data.history'));
    }

    public function test_account_with_active_order_cannot_be_deleted()
    {
        $order = $this->placed();
        $this->deleteJson('/api/v1/me')->assertUnprocessable();
        $order->update(['status' => OrderStatus::Issued]);
        $this->deleteJson('/api/v1/me')->assertOk();
        $this->assertNull($order->fresh()->user_id);
        $this->assertSame('Zmazaný účet', $order->fresh()->customer_name);
    }
}
