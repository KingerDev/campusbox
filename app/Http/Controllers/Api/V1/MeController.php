<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateMeRequest;
use App\Http\Resources\UserResource;
use App\Models\OrderItem;
use App\Models\PushToken;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MeController extends Controller
{
    public function show(Request $request): UserResource
    {
        return (new UserResource($request->user()))->additional(['meta' => ['impact' => $this->impact($request->user())]]);
    }

    public function update(UpdateMeRequest $request): UserResource
    {
        $request->user()->update($request->validated());

        return new UserResource($request->user());
    }

    /** Zmazanie účtu študenta. História objednávok podniku ostáva, ale bez väzby na osobu. */
    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->memberships()->exists()) {
            throw ValidationException::withMessages(['account' => 'Tento účet patrí aj k podniku. Zmazať ho môžeš v nastaveniach panela.']);
        }
        if ($user->orders()->whereIn('status', array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->isActive()))->exists()) {
            throw ValidationException::withMessages(['account' => 'Máš aktívnu rezerváciu. Najprv ju vyzdvihni alebo zruš.']);
        }

        DB::transaction(function () use ($user) {
            $user->orders()->update(['customer_name' => 'Zmazaný účet', 'delivery_address' => null]);
            $user->tokens()->delete();
            $user->delete();
        });

        return response()->json(['data' => ['ok' => true]]);
    }

    public function storePushToken(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255', 'regex:/^Expo(nent)?PushToken\[[\w-]+\]$/'],
            'platform' => ['nullable', Rule::in(['ios', 'android'])],
        ]);

        // Telefón patrí tomu, kto je na ňom práve prihlásený.
        PushToken::updateOrCreate(['token' => $data['token']], ['user_id' => $request->user()->id, 'platform' => $data['platform'] ?? null]);

        return response()->json(['data' => ['ok' => true]], 201);
    }

    public function destroyPushToken(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:255']]);
        $request->user()->pushTokens()->where('token', $data['token'])->delete();

        return response()->json(['data' => ['ok' => true]]);
    }

    /** @return array<string, int|float> čísla do profilu: úspora a odhad vplyvu zachránených jedál */
    private function impact(User $user): array
    {
        $items = OrderItem::whereHas('order', fn ($q) => $q->where('user_id', $user->id)->where('status', OrderStatus::Issued))->get();
        $meals = (int) $items->where('type', 'zachrana')->sum('quantity');
        $saved = $items->sum(fn (OrderItem $i) => $i->quantity * max(0, (float) ($i->regular_price ?? $i->unit_price) - (float) $i->unit_price));
        $cfg = config('campusbox.impact');
        $co2 = $meals * $cfg['co2_kg'];

        return [
            'saved_cents' => Money::cents($saved),
            'meals' => $meals,
            'co2_kg' => round($co2, 1),
            'food_kg' => round($meals * $cfg['food_kg'], 1),
            'car_km' => (int) round($co2 / $cfg['co2_per_km']),
            'milestone' => $cfg['milestone'],
        ];
    }
}
