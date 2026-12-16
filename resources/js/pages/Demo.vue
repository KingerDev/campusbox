<script setup lang="ts">
import CampusLogo from '@/components/landing/CampusLogo.vue';
import { Head } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Ukážka appky">
        <!-- Stránka je na prezentácie, do vyhľadávačov nepatrí. -->
        <meta head-key="robots" name="robots" content="noindex" />
    </Head>
    <div class="flex min-h-screen flex-col bg-cb-cream font-archivo text-cb-ink antialiased">
        <header class="border-b-[1.5px] border-[rgba(120,80,50,.14)]">
            <div class="cb-container flex h-[72px] items-center justify-between gap-5">
                <a :href="route('home')" class="no-underline" aria-label="CampusBox – domov"><CampusLogo /></a>
                <a :href="route('home')" class="text-[15px] font-semibold text-cb-ink no-underline hover:text-cb-red">← Späť na úvod</a>
            </div>
        </header>

        <main class="cb-container flex flex-1 flex-col items-center justify-center py-8">
            <h1 class="cb-h2 text-center">Ako funguje CampusBox</h1>
            <p class="mt-3 text-center text-[17px] text-cb-taupe">Rezervácia balíčka z pohľadu študenta aj podniku.</p>
            <!-- Šírka podľa výšky okna, aby sa celé video zmestilo na obrazovku bez scrollovania. -->
            <video
                class="mt-7 block aspect-video w-full max-w-[max(320px,calc((100vh-290px)*16/9))] rounded-[20px] border-[1.5px] border-[rgba(120,80,50,.14)] shadow-[0_24px_60px_rgba(120,80,50,.18)]"
                src="/video/campusbox-ukazka.mp4"
                poster="/video/campusbox-ukazka-poster.jpg"
                controls
                playsinline
                preload="auto"
                aria-label="Ukážka appky CampusBox a panela pre podniky"
            />
        </main>
    </div>
</template>
