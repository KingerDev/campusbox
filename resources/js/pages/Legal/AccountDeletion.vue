<script setup lang="ts">
import LegalPage from '@/components/landing/LegalPage.vue';
</script>

<template>
    <LegalPage title="Zmazanie účtu" updated="2. 12. 2026">
        <p>Svoj účet v aplikácii CampusBox môžeš kedykoľvek zrušiť. Spolu s ním vymažeme aj osobné údaje, ktoré k nemu patria.</p>

        <h2>Ako zrušiť účet v aplikácii</h2>
        <ul>
            <li>Otvor aplikáciu CampusBox a prihlás sa.</li>
            <li>Choď do <strong>Profil → Zmazať účet</strong> a potvrď to.</li>
        </ul>
        <p>Ak máš rozbehnutú objednávku, najprv ju vyzdvihni alebo zruš. Účet, ktorý má prístup aj do panela podniku, zrušíš v nastaveniach panela.</p>

        <h2>Bez aplikácie</h2>
        <p>
            Ak aplikáciu už nemáš, napíš nám z e‑mailu, s ktorým si sa registroval, na
            <a href="mailto:ahoj@campusbox.sk?subject=Zmazanie%20%C3%BA%C4%8Dtu">ahoj@campusbox.sk</a> s predmetom „Zmazanie účtu“. Účet zrušíme najneskôr
            do 30 dní a potvrdíme ti to e‑mailom.
        </p>

        <h2>Čo vymažeme</h2>
        <ul>
            <li>meno, e‑mail, heslo a prepojenie na Apple alebo Google účet,</li>
            <li>overenie štúdia (ISIC alebo univerzitný e‑mail),</li>
            <li>obľúbené podniky, nastavenia notifikácií a push tokeny,</li>
            <li>adresy doručenia v objednávkach.</li>
        </ul>

        <h2>Čo si musíme ponechať</h2>
        <p>
            Záznamy o objednávkach a platbách (suma, podnik, dátum) uchovávame bez tvojho mena tak dlho, ako vyžadujú účtovné predpisy, najviac 10
            rokov. Viac v <a :href="route('legal.privacy')">zásadách ochrany osobných údajov</a>.
        </p>
    </LegalPage>
</template>
