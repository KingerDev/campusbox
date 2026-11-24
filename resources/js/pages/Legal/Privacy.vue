<script setup lang="ts">
import LegalPage from '@/components/landing/LegalPage.vue';
</script>

<template>
    <LegalPage title="Ochrana osobných údajov" updated="24. 11. 2026">
        <p>
            Tu nájdeš, aké osobné údaje spracúvame, keď používaš mobilnú aplikáciu CampusBox alebo panel pre podniky na campusbox.sk, prečo to robíme
            a aké máš práva. Údaje zbierame len v rozsahu, ktorý je potrebný na fungovanie služby.
        </p>

        <h2>1. Kto je prevádzkovateľ</h2>
        <p>
            Prevádzkovateľom je <mark>meno a priezvisko prevádzkovateľa</mark>, <mark>adresa</mark>. V otázkach osobných údajov nás kontaktuj na
            <a href="mailto:ahoj@campusbox.sk">ahoj@campusbox.sk</a>.
        </p>

        <h2>2. Aké údaje spracúvame</h2>
        <h3>Účet</h3>
        <ul>
            <li>meno, e‑mail a heslo (heslo ukladáme len v zašifrovanej podobe, nikto ho nevidí),</li>
            <li>
                pri prihlásení cez Apple alebo Google: identifikátor účtu u Apple alebo Google, e‑mail a meno, ak ich poskytovateľ odovzdá (pri Apple
                môžeš použiť skrytý e‑mail).
            </li>
        </ul>
        <h3>Overenie štúdia</h3>
        <ul>
            <li>číslo preukazu ISIC alebo univerzitný e‑mail, názov školy a dátum, do ktorého overenie platí.</li>
        </ul>
        <h3>Objednávky</h3>
        <ul>
            <li>čo, v ktorom podniku a na kedy si si objednal, suma, stav objednávky a prípadné vrátenie peňazí,</li>
            <li>hodnotenia a nahlásené problémy s objednávkou,</li>
            <li>adresa doručenia, ak si necháš jedlo doniesť,</li>
            <li>obľúbené podniky a nastavenia notifikácií.</li>
        </ul>
        <h3>Platby</h3>
        <p>
            Platby spracúva spoločnosť Stripe. Údaje o tvojej karte nevidíme ani neukladáme – máme len identifikátor platby, sumu a informáciu, či
            prebehla alebo bola vrátená. Pri Apple Pay a Google Pay platí aj ich ochrana osobných údajov.
        </p>
        <h3>Poloha</h3>
        <p>
            Ak povolíš prístup k polohe, aplikácia ju použije len v tvojom telefóne na zoradenie podnikov podľa vzdialenosti a na mapu. Na náš server
            tvoju polohu neposielame a neukladáme.
        </p>
        <h3>Notifikácie</h3>
        <p>Ak povolíš notifikácie, uložíme identifikátor zariadenia (push token), aby sme ti mohli poslať správu o objednávke alebo novej ponuke.</p>
        <h3>Podniky</h3>
        <p>Pri podnikoch spracúvame meno a e‑mail ľudí s prístupom do panela a kontaktné a fakturačné údaje podniku.</p>
        <h3>Bezpečnosť</h3>
        <p>Pri prihlasovaní dočasne evidujeme IP adresu a počet pokusov, aby sme zabránili hádaniu hesiel.</p>

        <h2>3. Prečo a na akom základe</h2>
        <ul>
            <li>
                <strong>Plnenie zmluvy</strong> – vedenie účtu, overenie, že si študent (služba je určená len študentom), vybavenie objednávky,
                platba, vrátenie peňazí a notifikácie o stave objednávky.
            </li>
            <li>
                <strong>Oprávnený záujem</strong> – bezpečnosť účtov, predchádzanie podvodom a zneužitiu študentských cien, riešenie sporov a
                zlepšovanie služby.
            </li>
            <li>
                <strong>Súhlas</strong> – notifikácie o nových ponukách v okolí a od obľúbených podnikov a prístup k polohe. Súhlas môžeš kedykoľvek
                odvolať v nastaveniach telefónu alebo v profile v aplikácii.
            </li>
            <li><strong>Zákonná povinnosť</strong> – uchovávanie účtovných dokladov o platbách.</li>
        </ul>

        <h2>4. Komu údaje odovzdávame</h2>
        <ul>
            <li>
                <strong>Podniku, v ktorom si objednávaš</strong> – vidí tvoje krstné meno so začiatočným písmenom priezviska (napr. „Gréta V.“), obsah
                objednávky, čas vyzdvihnutia a pri donáške adresu. Tvoj e‑mail ani číslo ISIC nevidí.
            </li>
            <li><strong>Stripe</strong> (Stripe Payments Europe, Ltd., Írsko) – spracovanie platieb a vrátení.</li>
            <li><strong>Apple a Google</strong> – prihlásenie cez ich účet a doručovanie notifikácií do telefónu.</li>
            <li><strong>Expo</strong> (650 Industries, Inc., USA) – odosielanie notifikácií do aplikácie.</li>
            <li><strong>Poskytovateľ hostingu</strong> – <mark>názov poskytovateľa servera</mark>, kde beží naša databáza.</li>
            <li><strong>Poskytovateľ e‑mailov</strong> – <mark>názov služby na odosielanie e‑mailov</mark> (overovacie a systémové e‑maily).</li>
        </ul>
        <p>Údaje nepredávame a nepoužívame ich na cielenú reklamu.</p>

        <h2>5. Prenos mimo EÚ</h2>
        <p>
            Niektorí z uvedených poskytovateľov (Apple, Google, Expo, Stripe) môžu údaje spracúvať aj v USA. Prenos prebieha na základe rozhodnutia
            Európskej komisie o primeranosti (EU‑U.S. Data Privacy Framework) alebo štandardných zmluvných doložiek.
        </p>

        <h2>6. Ako dlho údaje uchovávame</h2>
        <ul>
            <li>údaje účtu kým účet používaš; po zrušení účtu ich vymažeme,</li>
            <li>objednávky a platby uchovávame bez prepojenia na tvoj účet tak dlho, ako vyžadujú účtovné predpisy (do 10 rokov),</li>
            <li>overenie štúdia platí do konca semestra, potom ho treba obnoviť,</li>
            <li>jednorazové kódy (napr. na obnovu hesla) platia niekoľko minút a po použití strácajú platnosť,</li>
            <li>push token do odhlásenia alebo zrušenia účtu.</li>
        </ul>

        <h2>7. Tvoje práva</h2>
        <ul>
            <li>vedieť, aké údaje o tebe máme, a dostať ich kópiu,</li>
            <li>opraviť nesprávne údaje (väčšinu zmeníš priamo v profile),</li>
            <li>vymazať údaje – účet zrušíš v aplikácii v <strong>Profil → Zmazať účet</strong>, alebo nám napíš,</li>
            <li>obmedziť spracúvanie a namietať proti spracúvaniu na základe oprávneného záujmu,</li>
            <li>prenositeľnosť údajov,</li>
            <li>kedykoľvek odvolať súhlas,</li>
            <li>
                podať sťažnosť na Úrad na ochranu osobných údajov SR, Hraničná 12, 820 07 Bratislava,
                <a href="https://dataprotection.gov.sk" target="_blank" rel="noopener">dataprotection.gov.sk</a>.
            </li>
        </ul>
        <p>Žiadosť pošli na <a href="mailto:ahoj@campusbox.sk">ahoj@campusbox.sk</a>, vybavíme ju najneskôr do mesiaca.</p>

        <h2>8. Bezpečnosť a vek</h2>
        <p>
            Komunikácia s aplikáciou je šifrovaná a k údajom majú prístup len ľudia, ktorí ich potrebujú na prevádzku služby. Služba je určená
            študentom vysokých škôl, nie deťom mladším ako 16 rokov.
        </p>

        <h2>9. Zmeny</h2>
        <p>Ak tieto zásady zmeníme, aktualizujeme dátum hore a o podstatných zmenách ťa upozorníme v aplikácii.</p>
    </LegalPage>
</template>
