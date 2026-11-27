<script setup lang="ts">
import { etaState, useOrderActions } from '@/composables/useOrderActions';
import { fulfilmentLabel } from '@/composables/usePanel';
import { computed, ref, watch } from 'vue';
import PChip from './PChip.vue';

const { closeEta, reschedule } = useOrderActions();

type Shift = number | 'custom';
const shift = ref<Shift>(10);
const custom = ref('');

const order = computed(() => etaState.order);

const pad = (n: number) => String(n).padStart(2, '0');
const toMin = (t: string) => {
    const [h, m] = t.split(':').map(Number);
    return h * 60 + m;
};
const fromMin = (t: number) => pad(Math.floor(t / 60) % 24) + ':' + pad(t % 60);
const nowMin = () => {
    const d = new Date();
    return d.getHours() * 60 + d.getMinutes();
};

// Posun rátame od pôvodného času; ak už prešiel (alebo čas nebol zadaný), od teraz.
const base = computed(() => {
    const eta = order.value?.eta;
    return eta ? Math.max(toMin(eta), nowMin()) : nowMin();
});

watch(order, (o) => {
    if (!o) return;
    shift.value = o.eta ? 10 : 15;
    custom.value = fromMin(base.value + 20);
});

const opts = computed<[Shift, string][]>(() => [
    ...([5, 10, 15, 20, 30] as const).map((m): [Shift, string] => [m, order.value?.eta ? `+${m} min` : `o ${m} min`]),
    ['custom', 'Vlastný čas'],
]);

const newTime = computed<string | null>(() => {
    if (shift.value === 'custom') return custom.value ? custom.value.padStart(5, '0') : null;
    return fromMin(base.value + shift.value);
});

const earlier = computed(() => !!(order.value?.eta && newTime.value && toMin(newTime.value) < toMin(order.value.eta)));
const unchanged = computed(() => !!order.value?.eta && newTime.value === order.value.eta);

/** Pri donáške vidí študent čas doručenia (príprava + ~20 min cesty). */
const shownTime = computed(() => (newTime.value && order.value?.delivery ? fromMin(toMin(newTime.value) + 20) : newTime.value));

const submit = () => {
    if (!order.value || !newTime.value || unchanged.value) return;
    reschedule(order.value, newTime.value);
    closeEta();
};
</script>

<template>
    <Transition
        enter-from-class="opacity-0"
        leave-to-class="opacity-0"
        enter-active-class="transition-opacity"
        leave-active-class="transition-opacity"
    >
        <div
            v-if="order"
            class="fixed inset-0 z-[60] box-border flex items-end justify-center bg-[rgba(42,29,22,.32)] p-3 backdrop-blur-[6px] sm:items-center sm:p-6"
            @click.self="closeEta"
            @keydown.esc="closeEta"
        >
            <div
                role="dialog"
                aria-modal="true"
                aria-labelledby="eta-title"
                class="pglass box-border flex max-h-full w-full max-w-[520px] flex-col gap-4 overflow-y-auto rounded-[30px] p-[22px]"
            >
                <div class="flex items-center justify-between">
                    <span id="eta-title" class="text-2xl font-black tracking-[-.02em]">{{
                        order.eta ? 'Zmeniť čas prípravy' : 'Nastaviť čas prípravy'
                    }}</span>
                    <button
                        type="button"
                        class="flex h-10 w-10 items-center justify-center rounded-full bg-white/80 text-lg font-bold"
                        aria-label="Zavrieť"
                        @click="closeEta"
                    >
                        ✕
                    </button>
                </div>

                <div class="flex flex-col gap-1 rounded-[22px] bg-white px-4 py-3.5">
                    <div class="flex justify-between">
                        <span class="font-mono text-base font-extrabold">{{ order.code }}</span>
                        <span v-if="order.eta" class="text-[13px] font-bold text-cb-taupe">teraz pripravené o {{ order.eta }}</span>
                    </div>
                    <span class="text-[15px] font-bold">{{ order.name }}</span>
                    <span class="text-sm text-cb-taupe">{{ order.items }}</span>
                    <span class="text-[13px] font-bold">{{ fulfilmentLabel(order) }}</span>
                </div>

                <div class="flex flex-col gap-2">
                    <span class="text-[13px] font-bold">{{ order.eta ? 'O koľko sa to zdrží?' : 'Kedy bude pripravené?' }}</span>
                    <div class="flex flex-wrap gap-1.5">
                        <PChip v-for="[v, l] in opts" :key="String(v)" size="lg" :on="shift === v" @click="shift = v">{{ l }}</PChip>
                    </div>
                    <label v-if="shift === 'custom'" class="flex items-center gap-2.5 text-[13px] font-bold">
                        Pripravené o
                        <input
                            v-model="custom"
                            type="time"
                            class="h-[42px] rounded-[14px] border-[1.5px] border-[rgba(120,80,50,.3)] bg-white px-3 text-base font-bold"
                        />
                    </label>
                    <span v-if="shift === 'custom'" class="text-[12.5px] text-cb-taupe"
                        >Vlastným časom môžete nastaviť aj skorší čas, ak budete hotoví skôr.</span
                    >
                </div>

                <div class="flex flex-col gap-0.5 rounded-[22px] bg-[rgba(21,128,61,.12)] px-4 py-3.5">
                    <span class="text-[12.5px] font-bold text-cb-green">
                        {{ order.delivery ? 'Študent uvidí doručenie približne o' : 'Študent dostane upozornenie · pripravené o' }}
                    </span>
                    <span class="text-[26px] font-black tracking-[-.02em] text-cb-green">
                        {{ shownTime ?? '—' }}
                        <span v-if="order.eta && newTime && !unchanged" class="text-base font-bold text-cb-taupe line-through">{{
                            order.delivery ? fromMin(toMin(order.eta) + 20) : order.eta
                        }}</span>
                    </span>
                    <span class="text-[12.5px] leading-[1.4] text-cb-green">
                        {{
                            unchanged
                                ? 'Čas je rovnaký ako doteraz.'
                                : earlier
                                  ? 'Študentovi dáme vedieť, že jedlo bude hotové skôr.'
                                  : 'Študentovi dáme vedieť, že sa jedlo trochu zdrží. Rezervácia ostáva platná.'
                        }}
                    </span>
                </div>

                <button type="button" class="pbtn pbtn-red" :disabled="!newTime || unchanged" @click="submit">
                    <span>{{ newTime ? 'Uložiť · pripravené o ' + newTime : 'Vyberte čas' }}</span
                    ><span>✓</span>
                </button>
            </div>
        </div>
    </Transition>
</template>
