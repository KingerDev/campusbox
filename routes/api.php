<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CheckoutController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\StudentVerificationController;
use App\Models\OrderReport;
use App\Models\Rating;
use Illuminate\Support\Facades\Route;

/*
 * API študentskej appky. Používateľ je vždy ten z tokenu (auth:sanctum) – žiadne user_id z požiadavky.
 * Verejné sú len prihlásenie, nastavenia appky a webhook platobnej brány (ten sa overuje podpisom).
 */
Route::prefix('v1')->group(function () {
    Route::get('config', fn () => response()->json(['data' => [
        'stripe_key' => config('campusbox.stripe.key'),
        'fake_payments' => ! config('campusbox.stripe.secret'),
        'rating_tags' => Rating::TAGS,
        'report_reasons' => collect(OrderReport::REASONS)->map(fn ($r, $k) => ['key' => $k, 'label' => $r[0], 'instant_refund' => $r[1]])->values(),
        'cancel_minutes_before' => config('campusbox.cancel_minutes_before'),
        'auto_refund_minutes_after' => config('campusbox.auto_refund_minutes_after'),
    ]]));

    Route::middleware('throttle:10,1')->group(function () {
        Route::post('auth/register', [AuthController::class, 'register']);
        Route::post('auth/login', [AuthController::class, 'login']);
        Route::post('auth/password/forgot', [AuthController::class, 'forgot']);
        Route::post('auth/password/reset', [AuthController::class, 'reset']);
        Route::post('auth/apple', [AuthController::class, 'apple']);
        Route::post('auth/google', [AuthController::class, 'google']);
    });

    Route::post('stripe/webhook', [CheckoutController::class, 'webhook']);

    Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::put('me/password', [AuthController::class, 'changePassword'])->middleware('throttle:10,1');

        Route::get('me', [MeController::class, 'show']);
        Route::patch('me', [MeController::class, 'update']);
        Route::delete('me', [MeController::class, 'destroy']);
        Route::post('push-tokens', [MeController::class, 'storePushToken']);
        Route::delete('push-tokens', [MeController::class, 'destroyPushToken']);

        Route::middleware('throttle:10,1')->group(function () {
            Route::post('student/isic', [StudentVerificationController::class, 'isic']);
            Route::post('student/email', [StudentVerificationController::class, 'email']);
            Route::post('student/email/verify', [StudentVerificationController::class, 'verifyEmail']);
        });

        // Ponuky a objednávky len pre overených študentov.
        Route::middleware('student')->group(function () {
            Route::get('offers', [CatalogController::class, 'offers']);
            Route::get('businesses/{business}', [CatalogController::class, 'business'])->whereNumber('business');
            Route::get('favorites', [CatalogController::class, 'favorites']);
            Route::put('businesses/{business}/favorite', [CatalogController::class, 'favorite'])->whereNumber('business');
            Route::delete('businesses/{business}/favorite', [CatalogController::class, 'unfavorite'])->whereNumber('business');

            Route::middleware('throttle:20,1')->group(function () {
                Route::post('checkouts', [CheckoutController::class, 'store']);
                Route::post('checkouts/{checkout}/complete', [CheckoutController::class, 'complete']);
                Route::post('orders/{order}/cancel', [OrderController::class, 'cancel']);
                Route::post('orders/{order}/report', [OrderController::class, 'report']);
                Route::post('orders/{order}/rating', [OrderController::class, 'rate']);
            });
        });

        // Vlastné rezervácie vidí aj študent, ktorému medzitým vypršalo overenie.
        Route::get('orders', [OrderController::class, 'index']);
        Route::get('orders/{order}', [OrderController::class, 'show']);
    });
});
