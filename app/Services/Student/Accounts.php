<?php

namespace App\Services\Student;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class Accounts
{
    /** Nájde účet podľa e‑mailu alebo ho založí (prvé prihlásenie cez Apple / Google, heslo si môže nastaviť cez obnovu). */
    public function forEmail(string $email, ?string $name = null): User
    {
        $email = Str::lower(trim($email));
        $user = User::where('email', $email)->first();

        if (! $user) {
            $user = new User(['name' => $name ?: self::nameFromEmail($email), 'email' => $email, 'password' => Str::random(40)]);
            $user->email_verified_at = now();
            $user->save();
        } elseif ($user->email_verified_at === null) {
            // Apple / Google e‑mail overili.
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $user;
    }

    /**
     * Účet pre prihlásenie cez Apple / Google.
     *
     * @param  array{sub: string, email: ?string, email_verified: bool, name: ?string}  $identity
     */
    public function forProvider(string $provider, array $identity, ?string $name = null): ?User
    {
        $column = $provider.'_id';
        if ($user = User::where($column, $identity['sub'])->first()) {
            return $user;
        }
        // K existujúcemu účtu pripájame len e‑mail, ktorý poskytovateľ overil – inak by sa dal účet prevziať.
        if (! $identity['email'] || ! $identity['email_verified']) {
            return null;
        }

        $user = $this->forEmail($identity['email'], $name ?: $identity['name']);
        $user->forceFill([$column => $identity['sub']])->save();

        return $user;
    }

    /** Overenie študenta platí do konca semestra: zimný do konca februára, letný do konca septembra. */
    public static function semesterEnd(?CarbonImmutable $now = null): CarbonImmutable
    {
        $now ??= CarbonImmutable::now();

        return match (true) {
            $now->month >= 9 => $now->addYear()->setDate($now->year + 1, 2, 1)->endOfMonth()->startOfDay(),
            $now->month <= 2 => $now->setDate($now->year, 2, 1)->endOfMonth()->startOfDay(),
            default => $now->setDate($now->year, 9, 30)->startOfDay(),
        };
    }

    public function markVerified(User $user, string $method, array $extra = []): void
    {
        $user->forceFill($extra + [
            'student_verified_at' => now(),
            'student_verified_until' => self::semesterEnd(),
            'student_method' => $method,
        ])->save();
    }

    /** Názov univerzity podľa domény e‑mailu (aj subdomény), alebo null pre neznámu doménu. */
    public static function universityFor(string $email): ?string
    {
        $domain = Str::lower(Str::after($email, '@'));
        foreach ((array) config('campusbox.university_domains') as $known => $name) {
            if ($domain === $known || str_ends_with($domain, '.'.$known)) {
                return $name;
            }
        }

        return null;
    }

    /** „greta.veselska42@gmail.com“ → „Greta Veselska“ */
    public static function nameFromEmail(string $email): string
    {
        $local = preg_replace('/\d+/', '', Str::before($email, '@'));
        $name = Str::title(trim(str_replace(['.', '_', '-', '+'], ' ', (string) $local)));

        return $name !== '' ? Str::limit($name, 60, '') : 'Študent';
    }
}
