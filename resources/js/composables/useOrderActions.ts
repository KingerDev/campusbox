import { router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import type { PanelOrder } from './usePanel';

/** Zdieľaný stav: ktorá objednávka sa práve potvrdzuje (modal je v layoute). */
export const confirmState = reactive<{ order: PanelOrder | null }>({ order: null });

/** Aktuálny čas v minútach, obnovuje sa každých 30 s (na zvýraznenie meškajúcich objednávok). */
const nowMin = ref(0);
const tick = () => {
    const d = new Date();
    nowMin.value = d.getHours() * 60 + d.getMinutes();
};
tick();
if (typeof window !== 'undefined') window.setInterval(tick, 30_000);

/** Pripravuje sa a sľúbený čas už uplynul – študent čaká. */
export const isOverdue = (order: PanelOrder) => {
    if (order.status !== 'prip' || !order.eta) return false;
    const [h, m] = order.eta.split(':').map(Number);
    return nowMin.value > h * 60 + m;
};

/** Objednávka, ktorej sa práve mení čas „pripravené o“ (napr. pri zdržaní). */
export const etaState = reactive<{ order: PanelOrder | null }>({ order: null });

const post = (order: PanelOrder, action: string, data: Record<string, unknown> = {}) =>
    router.post(route(`panel.orders.${action}`, order.id), data, { preserveScroll: true });

export function useOrderActions() {
    const openConfirm = (order: PanelOrder) => (confirmState.order = order);
    const closeConfirm = () => (confirmState.order = null);
    const confirm = (order: PanelOrder, eta: string | null) => post(order, 'confirm', { eta });
    const reject = (order: PanelOrder, reason: string) => post(order, 'reject', { reason });
    const openEta = (order: PanelOrder) => (etaState.order = order);
    const closeEta = () => (etaState.order = null);
    const reschedule = (order: PanelOrder, eta: string) => post(order, 'reschedule', { eta });
    /** Druhá akcia pri objednávke, ktorá sa pripravuje: zmeniť (alebo doplniť) čas. */
    const etaActionFor = (order: PanelOrder) =>
        order.status === 'prip'
            ? {
                  label: isOverdue(order) ? `Mešká (${order.eta}) · posunúť čas` : order.eta ? `Zmeniť čas (${order.eta})` : 'Nastaviť čas',
                  overdue: isOverdue(order),
                  run: () => openEta(order),
              }
            : null;
    const ready = (order: PanelOrder) => post(order, 'ready');
    const handover = (order: PanelOrder) => post(order, 'handover');
    const issue = (order: PanelOrder) => post(order, 'issue');
    const goIssue = (order: PanelOrder) => router.get(route('panel.issue'), { kod: order.code.slice(3) });

    /** Hlavná akcia pre riadok objednávky podľa stavu (ako `actOf` v dizajne). */
    const actionFor = (order: PanelOrder): { label: string; bg: string; run: () => void } | null => {
        if (order.delivery && order.status === 'hot') return { label: 'Odovzdať kuriérovi', bg: '#2A1D16', run: () => handover(order) };
        switch (order.status) {
            case 'cesta':
                return { label: 'Doručené', bg: '#15803D', run: () => issue(order) };
            case 'nova':
                return { label: 'Potvrdiť', bg: '#DB3B22', run: () => openConfirm(order) };
            case 'prip':
                return { label: 'Pripravené', bg: '#C2560C', run: () => ready(order) };
            case 'hot':
                return { label: 'Vydať', bg: '#2A1D16', run: () => goIssue(order) };
            default:
                return null;
        }
    };

    return { openConfirm, closeConfirm, confirm, reject, openEta, closeEta, reschedule, etaActionFor, ready, handover, issue, goIssue, actionFor };
}
