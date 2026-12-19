<script setup>
import { computed } from 'vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';

/** One dashboard notice: its level in a word and a colour, what it says, and the page to act on it. */
const props = defineProps({ notice: { type: Object, required: true } });

const looks = {
    danger: { icon: 'exclamationTriangle', panel: 'border-danger-border border-l-danger bg-danger-bg', tag: 'bg-danger text-white', mark: 'text-danger-fg' },
    warning: { icon: 'exclamationTriangle', panel: 'border-warning-border border-l-warning bg-warning-bg', tag: 'bg-warning text-white', mark: 'text-warning-fg' },
    info: { icon: 'info', panel: 'border-border border-l-primary bg-surface', tag: 'bg-surface-muted text-text', mark: 'text-link' },
};
const look = computed(() => looks[props.notice.level] ?? looks.info);
</script>

<template>
    <div class="flex flex-col gap-3 rounded-xl border border-l-4 px-4 py-3 sm:flex-row sm:items-center" :class="look.panel">
        <span class="flex shrink-0 items-center gap-2" :class="look.mark">
            <Icon :name="look.icon" size="sm" />
            <span class="rounded px-1.5 py-0.5 text-[0.6875rem] font-semibold tracking-wide whitespace-nowrap uppercase" :class="look.tag">{{ notice.tag }}</span>
        </span>
        <div class="min-w-0 flex-1 text-sm">
            <p class="font-semibold text-text">{{ notice.title }}</p>
            <p class="mt-0.5 text-text-muted">{{ notice.message }}</p>
        </div>
        <Button v-if="notice.href" :href="notice.href" size="sm" :variant="notice.level === 'info' ? 'outline' : 'primary'" class="shrink-0 whitespace-nowrap print:hidden">{{ notice.action }}</Button>
    </div>
</template>
