<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Mail\AppCode;
use App\Models\User;
use App\Services\Student\Accounts;
use App\Services\Student\IdentityTokens;
use App\Services\Student\LoginCodes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Prihlásenie do appky: e‑mail + heslo, Apple, Google. Zabudnuté heslo sa obnoví kódom z e‑mailu. */
class AuthController extends Controller
{
    public function __construct(private Accounts $accounts, private LoginCodes $codes) {}

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], self::messages());
        $email = Str::lower($data['email']);

        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'S týmto e‑mailom už účet existuje. Prihlás sa, alebo si obnov heslo.']);
        }

        $user = User::create(['name' => trim($data['name']), 'email' => $email, 'password' => $data['password']]);

        return $this->signedIn($user, $request, 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255'], 'password' => ['required', 'string', 'max:255']], self::messages());
        $key = 'app-password:'.Str::lower($data['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Priveľa pokusov. Skús to znova o '.RateLimiter::availableIn($key).' s.']);
        }

        $user = User::where('email', Str::lower($data['email']))->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['email' => 'Nesprávny e‑mail alebo heslo.']);
        }
        RateLimiter::clear($key);

        return $this->signedIn($user, $request);
    }

    /** Pošle kód na obnovu hesla. Odpoveď je rovnaká, či účet existuje alebo nie. */
    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:255']], self::messages());
        $email = Str::lower($data['email']);

        // Okrem limitu na IP (routa) aj limit na schránku, aby sa nedala zahltiť cudzia adresa.
        if (RateLimiter::tooManyAttempts('app-reset:'.$email, 5)) {
            throw ValidationException::withMessages(['email' => 'Priveľa pokusov. Skús to znova o '.RateLimiter::availableIn('app-reset:'.$email).' s.']);
        }
        RateLimiter::hit('app-reset:'.$email, 600);

        $debug = [];
        if ($user = User::where('email', $email)->first()) {
            [$code, $token] = $this->codes->issue('reset', $email, $user);
            Mail::to($email)->send(new AppCode('reset', $code, $token));
            // Len lokálny vývoj: kód vrátime v odpovedi, aby sa dalo testovať bez schránky.
            $debug = app()->environment('local') ? ['debug_code' => $code] : [];
        }

        return response()->json(['data' => ['sent' => true] + $debug], 202);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'max:12'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], self::messages());

        $record = $this->codes->redeemCode('reset', $data['email'], $data['code']);
        $user = $record?->user;
        if (! $user) {
            throw ValidationException::withMessages(['code' => 'Kód neplatí alebo už vypršal. Pošli si nový.']);
        }

        DB::transaction(function () use ($user, $data) {
            $user->forceFill(['password' => $data['password'], 'email_verified_at' => $user->email_verified_at ?? now()])->save();
            // Nové heslo odhlási všetky ostatné zariadenia.
            $user->tokens()->delete();
        });

        return $this->signedIn($user, $request);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:sanctum'],
            'password' => ['required', 'confirmed', Password::min(8), 'different:current_password'],
        ], self::messages() + ['current_password.current_password' => 'Súčasné heslo nesedí.', 'password.different' => 'Nové heslo musí byť iné ako súčasné.']);

        $user = $request->user();
        $user->forceFill(['password' => $data['password']])->save();
        // Ostatné zariadenia odhlásime, toto ostane prihlásené.
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();

        return response()->json(['data' => ['ok' => true]]);
    }

    public function apple(Request $request, IdentityTokens $tokens): JsonResponse
    {
        $data = $request->validate(['identity_token' => ['required', 'string', 'max:5000'], 'name' => ['nullable', 'string', 'max:80']]);

        return $this->viaProvider('apple', $tokens->verify('apple', $data['identity_token']), $data['name'] ?? null, $request);
    }

    public function google(Request $request, IdentityTokens $tokens): JsonResponse
    {
        $data = $request->validate(['id_token' => ['required', 'string', 'max:5000']]);

        return $this->viaProvider('google', $tokens->verify('google', $data['id_token']), null, $request);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['data' => ['ok' => true]]);
    }

    private function viaProvider(string $provider, ?array $identity, ?string $name, Request $request): JsonResponse
    {
        $user = $identity ? $this->accounts->forProvider($provider, $identity, $name) : null;
        if (! $user) {
            throw ValidationException::withMessages(['token' => 'Prihlásenie sa nepodarilo. Skús to znova alebo pokračuj e‑mailom.']);
        }

        return $this->signedIn($user, $request);
    }

    private function signedIn(User $user, Request $request, int $status = 200): JsonResponse
    {
        $device = Str::limit((string) $request->input('device_name', 'app'), 60, '');

        return response()->json(['data' => [
            'token' => $user->createToken($device, ['student'])->plainTextToken,
            'user' => new UserResource($user),
        ]], $status);
    }

    /** @return array<string, string> */
    private static function messages(): array
    {
        return [
            'name.required' => 'Napíš svoje meno.',
            'name.min' => 'Napíš svoje meno.',
            'email.required' => 'Zadaj e‑mail.',
            'email.email' => 'Skontroluj e‑mail, napr. meno@gmail.com',
            'password.required' => 'Zadaj heslo.',
            'password.min' => 'Heslo musí mať aspoň 8 znakov.',
            'password.confirmed' => 'Heslá sa nezhodujú.',
            'current_password.required' => 'Zadaj súčasné heslo.',
        ];
    }
}
