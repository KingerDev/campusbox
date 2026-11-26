<?php

namespace App\Support;

/** Appka počíta v centoch (celé čísla), databáza panelu drží eurá s dvomi desatinnými miestami. */
class Money
{
    public static function cents(float|int|string|null $eur): int
    {
        return (int) round(((float) str_replace(',', '.', (string) ($eur ?? 0))) * 100);
    }

    public static function eur(int $cents): float
    {
        return round($cents / 100, 2);
    }

    /** „3,50 €“ */
    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, ',', ' ').' €';
    }
}
