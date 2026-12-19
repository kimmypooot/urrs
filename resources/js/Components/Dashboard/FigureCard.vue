<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import { useCountUp } from '@cscro8/ui/Composables/useCountUp';

/**
 * One headline figure. With `href` the whole card opens the report behind it.
 * It rests as a plain card and turns CSC blue under the pointer or keyboard
 * focus, so one card is picked out rather than one always shouting.
 */
const props = defineProps({
    label: { type: String, required: true },
    /** null shows a dash: there was nothing to divide by. */
    value: { type: Number, default: null },
    money: { type: Boolean, default: false },
    icon: { type: String, required: true },
    tone: { type: String, default: 'primary', validator: (v) => ['primary', 'success', 'warning', 'danger'].includes(v) },
    href: { type: String, default: null },
});

// Money counts up in centavos: the shared counter works in whole numbers.
const counter = useCountUp(() => (props.value === null ? '—' : Math.round(props.value * (props.money ? 100 : 1))));
const shown = computed(() => {
    if (props.value === null) return '—';
    const n = Number(String(counter.value).replace(/,/g, '')) || 0;

    return props.money ? `₱${(n / 100).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}` : n.toLocaleString('en-PH');
});

const chips = {
    primary: 'bg-info-bg text-link',
    success: 'bg-success-bg text-success-fg',
    warning: 'bg-warning-bg text-warning-fg',
    danger: 'bg-danger-bg text-danger-fg',
};
</script>

<template>
    <component
        :is="href ? Link : 'div'"
        :href="href ?? undefined"
        class="group/figure relative isolate flex h-full flex-col gap-2 overflow-hidden rounded-xl border border-border bg-surface p-5 transition duration-200 ease-standard before:absolute before:inset-0 before:-z-10 before:bg-linear-to-br before:from-csc-blue-dark before:to-csc-blue before:opacity-0 before:transition-opacity before:duration-200 hover:-translate-y-0.5 hover:border-transparent hover:before:opacity-100 focus:outline-none focus-visible:border-transparent focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:before:opacity-100 motion-reduce:transition-none motion-reduce:before:transition-none motion-reduce:hover:translate-y-0"
    >
        <span class="flex h-10 w-10 items-center justify-center rounded-lg transition-colors duration-200 group-hover/figure:bg-white/20 group-hover/figure:text-white group-focus-visible/figure:bg-white/20 group-focus-visible/figure:text-white" :class="chips[tone]" aria-hidden="true">
            <Icon :name="icon" />
        </span>
        <span class="text-xs font-semibold tracking-wide text-text-muted uppercase transition-colors duration-200 group-hover/figure:text-white/90 group-focus-visible/figure:text-white/90">{{ label }}</span>
        <span class="text-2xl leading-tight font-semibold break-words text-text tabular-nums transition-colors duration-200 group-hover/figure:text-white group-focus-visible/figure:text-white">{{ shown }}</span>
        <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-text-muted transition-colors duration-200 group-hover/figure:text-white/90 group-focus-visible/figure:text-white/90"><slot /></span>
    </component>
</template>
