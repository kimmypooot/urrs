<script setup>
import { computed, ref } from 'vue';

/**
 * The period's collections as bars, by peso or by number of receipts: one axis,
 * one measure at a time. The same figures are in the table under it.
 */
const props = defineProps({
    trend: { type: Array, required: true },
    measure: { type: String, required: true, validator: (v) => ['amount', 'receipts'].includes(v) },
});

const count = (n) => Number(n).toLocaleString('en-PH');
const peso = (n) => `₱${Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const short = (n) => (props.measure === 'amount' ? `₱${Number(n).toLocaleString('en-US', { notation: 'compact', maximumFractionDigits: 1 })}` : count(n));

// Round steps (1, 2 or 5 times a power of ten), so the axis reads 0, 5K, 10K.
const ticks = computed(() => {
    const max = Math.max(1, ...props.trend.map((t) => t[props.measure]));
    const power = 10 ** Math.floor(Math.log10(max / 4));
    const step = Math.max(1, [1, 2, 5, 10].find((m) => m * power >= max / 4) * power);

    return Array.from({ length: Math.ceil(max / step) + 1 }, (_, i) => i * step);
});
const top = computed(() => ticks.value.at(-1));
const height = (t) => (t[props.measure] > 0 ? `${Math.max(1, (t[props.measure] / top.value) * 100)}%` : '0');

// Every date under its own bar would collide, so name about eight of them, and none too near the edge to fit.
const every = computed(() => Math.ceil(props.trend.length / 8));
const named = (i) => i % every.value === 0 && (props.trend.length <= 8 || props.trend.length - i >= 3);

const plot = ref(null);
const hovered = ref(null);
const show = (t, event) => {
    const bar = event.currentTarget.getBoundingClientRect();
    const box = plot.value.getBoundingClientRect();
    hovered.value = { t, x: Math.min(Math.max(bar.left + bar.width / 2 - box.left, 70), box.width - 70) };
};

const summary = computed(() => {
    const best = props.trend.reduce((a, b) => (b[props.measure] > a[props.measure] ? b : a));

    return `Bar chart of ${props.measure === 'amount' ? 'collections' : 'receipts issued'}, ${props.trend[0].label} to ${props.trend.at(-1).label}. Highest: ${best.label}, ${props.measure === 'amount' ? peso(best.amount) : count(best.receipts)}.`;
});
</script>

<template>
    <div>
        <div ref="plot" class="relative" role="img" :aria-label="summary" @pointerleave="hovered = null">
            <div v-if="hovered" class="pointer-events-none absolute top-0 z-10 -translate-x-1/2 rounded-md bg-text px-2.5 py-1 text-center text-xs whitespace-nowrap text-surface" :style="{ left: `${hovered.x}px` }">
                <span class="block font-semibold tabular-nums">{{ peso(hovered.t.amount) }}</span>
                {{ hovered.t.label }} · {{ count(hovered.t.receipts) }} receipt{{ hovered.t.receipts === 1 ? '' : 's' }}
            </div>

            <div class="flex pt-12">
                <div class="relative mr-2 h-44 w-12 shrink-0 text-[0.6875rem] text-text-muted tabular-nums sm:h-56 xl:h-72 2xl:h-56">
                    <span v-for="t in ticks" :key="t" class="absolute right-0 translate-y-1/2 leading-none" :style="{ bottom: `${(t / top) * 100}%` }">{{ short(t) }}</span>
                </div>
                <div class="min-w-0 flex-1 overflow-x-auto overflow-y-hidden">
                    <div :style="{ minWidth: `${trend.length * 14}px` }">
                        <div class="relative h-44 sm:h-56 xl:h-72 2xl:h-56">
                            <span v-for="t in ticks" :key="t" class="absolute inset-x-0 border-t" :class="t === 0 ? 'border-border-strong/60' : 'border-border'" :style="{ bottom: `${(t / top) * 100}%` }" />
                            <div class="absolute inset-0 flex items-end">
                                <div v-for="t in trend" :key="t.bucket" class="group flex h-full min-w-0 flex-1 items-end justify-center px-px" @pointerenter="show(t, $event)">
                                    <div class="w-full max-w-8 rounded-t bg-csc-blue-light transition-[height,background-color] duration-300 ease-standard group-hover:bg-primary motion-reduce:transition-none" :style="{ height: height(t) }" />
                                </div>
                            </div>
                        </div>
                        <div class="flex h-6" aria-hidden="true">
                            <div v-for="(t, i) in trend" :key="t.bucket" class="relative min-w-0 flex-1">
                                <span v-if="named(i)" class="absolute top-1.5 text-[0.6875rem] leading-none whitespace-nowrap text-text-muted" :class="trend.length <= 8 ? 'left-1/2 -translate-x-1/2' : 'left-0'">{{ t.label }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <details class="mt-3 text-sm">
            <summary class="cursor-pointer text-text-muted hover:text-text">View the chart as a table</summary>
            <div class="mt-2 max-h-72 overflow-auto">
                <table class="data-table" data-density="compact" data-sticky>
                    <caption class="sr-only">Receipts and collections for the reporting period</caption>
                    <thead><tr><th scope="col">Date</th><th scope="col" class="text-right">Receipts</th><th scope="col" class="text-right">Collections</th></tr></thead>
                    <tbody>
                        <tr v-for="t in trend" :key="t.bucket"><td>{{ t.label }}</td><td class="text-right tabular-nums">{{ count(t.receipts) }}</td><td class="text-right tabular-nums">{{ peso(t.amount) }}</td></tr>
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</template>
