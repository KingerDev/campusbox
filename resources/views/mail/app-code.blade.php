<x-mail::message>
@if ($student)
# Over, že študuješ

Ťukni na tlačidlo na telefóne, kde máš appku CampusBox. Tým potvrdíš, že tento univerzitný e‑mail je tvoj.

<x-mail::button :url="$url">
Overiť e‑mail
</x-mail::button>

Alebo v appke zadaj kód:
@else
# Obnova hesla

Niekto (dúfame, že ty) požiadal o nové heslo do appky CampusBox. V appke zadaj tento kód:
@endif

<x-mail::panel>
**{{ $code }}**
</x-mail::panel>

Kód platí {{ $minutes }} minút a dá sa použiť len raz. {{ $student ? 'Ak si o overenie nežiadal, e‑mail pokojne ignoruj.' : 'Ak si oň nežiadal, e‑mail pokojne ignoruj – tvoje heslo ostáva bez zmeny.' }}

Tím CampusBox
</x-mail::message>
