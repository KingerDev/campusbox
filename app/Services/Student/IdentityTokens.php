<?php

namespace App\Services\Student;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Overí identity token z „Sign in with Apple“ / Google proti verejným kľúčom poskytovateľa. */
class IdentityTokens
{
    private const PROVIDERS = [
        'apple' => ['keys' => 'https://appleid.apple.com/auth/keys', 'iss' => ['https://appleid.apple.com'], 'aud' => 'campusbox.apple_audiences'],
        'google' => ['keys' => 'https://www.googleapis.com/oauth2/v3/certs', 'iss' => ['https://accounts.google.com', 'accounts.google.com'], 'aud' => 'campusbox.google_audiences'],
    ];

    /**
     * @return array{sub: string, email: ?string, email_verified: bool, name: ?string}|null null = token neplatí
     */
    public function verify(string $provider, string $jwt): ?array
    {
        $cfg = self::PROVIDERS[$provider];
        $audiences = (array) config($cfg['aud']);

        try {
            $keys = Cache::remember("jwks:$provider", now()->addHours(12), fn () => Http::timeout(8)->get($cfg['keys'])->throw()->json());
            $claims = (array) JWT::decode($jwt, JWK::parseKeySet($keys, 'RS256'));
        } catch (Throwable) {
            return null;
        }

        $aud = (array) ($claims['aud'] ?? []);
        if (! in_array($claims['iss'] ?? null, $cfg['iss'], true) || $audiences === [] || array_intersect($aud, $audiences) === [] || empty($claims['sub'])) {
            return null;
        }

        return [
            'sub' => (string) $claims['sub'],
            'email' => isset($claims['email']) ? strtolower((string) $claims['email']) : null,
            // Apple posiela vždy overený e‑mail (ako true alebo "true"), Google podľa účtu.
            'email_verified' => filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOL),
            'name' => isset($claims['name']) ? (string) $claims['name'] : null,
        ];
    }
}
