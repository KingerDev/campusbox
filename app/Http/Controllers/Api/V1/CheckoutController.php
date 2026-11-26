<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreCheckoutRequest;
use App\Http\Resources\OrderResource;
use App\Models\Business;
use App\Models\Checkout;
use App\Services\Payments\PaymentGateway;
use App\Services\Student\Checkouts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use Throwable;

class CheckoutController extends Controller
{
    public function __construct(private Checkouts $checkouts, private PaymentGateway $gateway) {}

    /** Založí platbu za košík. Sumu počíta server. */
    public function store(StoreCheckoutRequest $request): JsonResponse
    {
        $data = $request->validated();
        $business = Business::visibleToStudents()->findOrFail($data['business_id']);
        $checkout = $this->checkouts->create($request->user(), $business, $data);

        return response()->json(['data' => [
            'id' => $checkout->id,
            'amount_cents' => $checkout->amount,
            'client_secret' => $checkout->client_secret,
            'fake' => $this->gateway->isFake(),
        ]], 201);
    }

    /** Po zaplatení v appke: overí platbu a vráti hotovú objednávku. */
    public function complete(Request $request, Checkout $checkout): OrderResource
    {
        Gate::authorize('update', $checkout);

        return new OrderResource($this->checkouts->complete($checkout)->load(['items', 'business', 'rating', 'report']));
    }

    /** Stripe webhook: poistka, keby appka po zaplatení spadla skôr, než stihne zavolať complete. */
    public function webhook(Request $request): JsonResponse
    {
        $secret = config('campusbox.stripe.webhook_secret');
        abort_unless($secret, 404);

        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), $secret);
        } catch (SignatureVerificationException|\UnexpectedValueException) {
            abort(400);
        }

        if ($event->type === 'payment_intent.succeeded') {
            $checkout = Checkout::where('payment_intent_id', $event->data->object->id)->first();
            try {
                $checkout && $this->checkouts->complete($checkout);
            } catch (Throwable $e) {
                // Vypredané medzitým = peniaze sú už vrátené; Stripe nemá dôvod webhook opakovať.
                Log::info('Stripe webhook: checkout sa nedokončil', ['checkout' => $checkout?->id, 'error' => $e->getMessage()]);
            }
        }

        return response()->json(['received' => true]);
    }
}
