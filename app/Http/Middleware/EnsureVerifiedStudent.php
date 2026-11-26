<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Ponuky a objednávky sú len pre študentov s platným overením (ISIC alebo univerzitný e‑mail). */
class EnsureVerifiedStudent
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isVerifiedStudent()) {
            return response()->json(['message' => 'Najprv over, že študuješ.', 'code' => 'student_unverified'], 403);
        }

        return $next($request);
    }
}
