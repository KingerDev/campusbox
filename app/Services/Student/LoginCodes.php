<?php

namespace App\Services\Student;

use App\Models\LoginCode;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Jednorazové kódy a odkazy z e‑mailu. V databáze sú len odtlačky, platia 15 minút
 * a po piatich zlých pokusoch sa kód zahodí.
 */
class LoginCodes
{
    public const MINUTES = 15;

    /** @return array{0: string, 1: string} [šesťmiestny kód, token do odkazu] */
    public function issue(string $purpose, string $email, ?User $user = null): array
    {
        $email = Str::lower(trim($email));
        LoginCode::where('purpose', $purpose)->where('email', $email)->whereNull('consumed_at')->delete();

        $code = (string) random_int(100000, 999999);
        $token = Str::random(48);

        LoginCode::create([
            'purpose' => $purpose,
            'email' => $email,
            'user_id' => $user?->id,
            'code_hash' => $this->hash($code),
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes(self::MINUTES),
        ]);

        return [$code, $token];
    }

    /** @param  User|null  $owner  pri overení študenta musí kód patriť prihlásenému účtu */
    public function redeemCode(string $purpose, string $email, string $code, ?User $owner = null): ?LoginCode
    {
        $record = LoginCode::where('purpose', $purpose)->where('email', Str::lower(trim($email)))
            ->when($owner, fn ($q) => $q->where('user_id', $owner->id))->latest('id')->first();
        if (! $record || ! $record->isUsable()) {
            return null;
        }

        $record->increment('attempts');
        if (! hash_equals($record->code_hash, $this->hash(preg_replace('/\D/', '', $code)))) {
            return null;
        }

        return $this->consume($record);
    }

    public function redeemToken(string $purpose, string $token, ?User $owner = null): ?LoginCode
    {
        $record = LoginCode::where('purpose', $purpose)->where('token_hash', hash('sha256', $token))
            ->when($owner, fn ($q) => $q->where('user_id', $owner->id))->first();

        return $record && $record->isUsable() ? $this->consume($record) : null;
    }

    private function consume(LoginCode $record): LoginCode
    {
        $record->forceFill(['consumed_at' => now()])->save();

        return $record;
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
