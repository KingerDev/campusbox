<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Favorite;
use App\Services\Student\Catalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Ponuky pre študentov: domov, mapa, detail podniku a obľúbené. */
class CatalogController extends Controller
{
    public function __construct(private Catalog $catalog) {}

    public function offers(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->catalog->cards($request->user())]);
    }

    public function business(Request $request, int $business): JsonResponse
    {
        return response()->json(['data' => $this->catalog->detail($request->user(), $this->visible($business))]);
    }

    /** Obľúbené podniky aj s dnešnými ponukami (prázdny zoznam = dnes bez ponuky). */
    public function favorites(Request $request): JsonResponse
    {
        $user = $request->user();
        $favorites = $user->favorites()->pluck('notify', 'business_id');
        $businesses = $this->catalog->businesses($favorites->keys()->all());
        $cards = collect($this->catalog->cards($user, $businesses))->groupBy('business.id');

        return response()->json(['data' => $businesses->map(fn (Business $b) => [
            'business' => $this->catalog->business($b, $favorites),
            'offers' => ($cards[$b->id] ?? collect())->map(fn (array $c) => collect($c)->except('business')->all())->values()->all(),
        ])->values()->all()]);
    }

    public function favorite(Request $request, int $business): JsonResponse
    {
        $data = $request->validate(['notify' => ['sometimes', 'boolean']]);
        $business = $this->visible($business);

        $favorite = Favorite::firstOrNew(['user_id' => $request->user()->id, 'business_id' => $business->id]);
        $favorite->notify = $data['notify'] ?? ($favorite->exists ? $favorite->notify : true);
        $favorite->save();

        return response()->json(['data' => ['favorite' => true, 'notify' => $favorite->notify]]);
    }

    public function unfavorite(Request $request, int $business): JsonResponse
    {
        $request->user()->favorites()->where('business_id', $business)->delete();

        return response()->json(['data' => ['favorite' => false, 'notify' => false]]);
    }

    /** Podnik, ktorý študenti smú vidieť (overený, nie ukážkový) – inak 404. */
    private function visible(int $id): Business
    {
        return $this->catalog->businesses([$id])->first() ?? abort(404);
    }
}
