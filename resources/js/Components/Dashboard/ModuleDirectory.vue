<script setup>
import { Link } from '@inertiajs/vue3';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';

/** Every module the person may open, one row per sidebar group: what the group is for, then its pages. */
defineProps({ groups: { type: Array, required: true } });

const notes = {
    Reports: 'Daily, period and accountability reports.',
    Maintenance: 'Funds, codes, fees and receipt numbers.',
    'Import & Export': 'Move records in and out of URRS.',
    Administration: 'Offices, officers, settings and backups.',
    Documentation: 'Guides and release information.',
};
</script>

<template>
    <Card title="All modules" description="Everything your account can open" icon="grid">
        <div class="-mb-5 divide-y divide-border border-t border-border">
            <section v-for="g in groups" :key="g.group" :aria-label="g.group" class="grid gap-3 py-5 lg:grid-cols-[15rem_minmax(0,1fr)] lg:gap-6">
                <header class="flex items-start gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-csc-blue text-white" aria-hidden="true"><Icon :name="g.icon" /></span>
                    <div class="min-w-0">
                        <h3 class="text-sm font-semibold text-text">{{ g.group }}</h3>
                        <p v-if="notes[g.group]" class="mt-0.5 text-xs text-text-muted">{{ notes[g.group] }}</p>
                    </div>
                </header>
                <ul class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                    <li v-for="item in g.items" :key="item.href">
                        <Link :href="item.href" class="group flex min-h-11 items-center gap-3 rounded-lg border border-border px-3 py-2 text-sm font-medium text-text transition-colors duration-150 hover:border-primary hover:bg-info-bg hover:text-link focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring">
                            <Icon :name="item.icon" size="sm" class="shrink-0 text-text-muted group-hover:text-link" />
                            <span class="min-w-0 flex-1">{{ item.label }}</span>
                            <Icon name="chevronRight" size="sm" class="shrink-0 text-text-muted opacity-50 transition group-hover:translate-x-0.5 group-hover:text-link group-hover:opacity-100 motion-reduce:transition-none" />
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
    </Card>
</template>
