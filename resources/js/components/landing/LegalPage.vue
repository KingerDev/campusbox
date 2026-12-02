<script setup lang="ts">
import CampusLogo from '@/components/landing/CampusLogo.vue';
import { Head } from '@inertiajs/vue3';

/** Spoločný vzhľad právnych stránok (ochrana osobných údajov, obchodné podmienky). */
defineProps<{ title: string; updated: string }>();
</script>

<template>
    <Head :title="title" />
    <div class="min-h-screen bg-cb-cream font-archivo text-cb-ink antialiased">
        <header class="sticky top-0 z-20 border-b-[1.5px] border-[rgba(120,80,50,.14)] bg-[rgba(255,246,234,.78)] backdrop-blur-[18px]">
            <div class="cb-container flex h-[72px] items-center justify-between gap-5">
                <a :href="route('home')" class="no-underline" aria-label="CampusBox – domov"><CampusLogo /></a>
                <a :href="route('home')" class="text-[15px] font-semibold text-cb-ink no-underline hover:text-cb-red">← Späť na úvod</a>
            </div>
        </header>

        <main class="cb-container pb-20 pt-12">
            <article class="cb-legal mx-auto max-w-[760px]">
                <p class="cb-eyebrow">Právne informácie</p>
                <h1 class="cb-h2 mt-3">{{ title }}</h1>
                <p class="mt-4 text-[15px] text-cb-taupe">Platné od {{ updated }}</p>
                <slot />
            </article>
        </main>

        <footer class="bg-cb-ink text-cb-cream">
            <div class="cb-container flex flex-wrap justify-between gap-3 py-6 text-[13px] text-[#9C8574]">
                <span>© {{ new Date().getFullYear() }} CampusBox</span>
                <span class="flex gap-4">
                    <a :href="route('legal.terms')" class="text-cb-cream no-underline hover:text-white">Obchodné podmienky</a>
                    <a :href="route('legal.privacy')" class="text-cb-cream no-underline hover:text-white">Ochrana osobných údajov</a>
                    <a :href="route('legal.account-deletion')" class="text-cb-cream no-underline hover:text-white">Zmazanie účtu</a>
                </span>
            </div>
        </footer>
    </div>
</template>

<style scoped>
.cb-legal :deep(h2) {
    margin: 44px 0 12px;
    font-size: 24px;
    font-weight: 900;
    letter-spacing: -0.02em;
}
.cb-legal :deep(h3) {
    margin: 24px 0 8px;
    font-size: 17px;
    font-weight: 800;
}
.cb-legal :deep(p),
.cb-legal :deep(li) {
    font-size: 16px;
    line-height: 1.65;
}
.cb-legal :deep(p) {
    margin: 10px 0;
}
.cb-legal :deep(ul) {
    margin: 10px 0;
    padding-left: 22px;
    list-style: disc;
}
.cb-legal :deep(li) {
    margin: 5px 0;
}
.cb-legal :deep(a) {
    color: #db3b22;
    font-weight: 600;
}
/* Údaj, ktorý treba pred zverejnením doplniť. */
.cb-legal :deep(mark) {
    background: #ffe08a;
    color: inherit;
    padding: 1px 5px;
    border-radius: 5px;
    font-weight: 600;
}
</style>
