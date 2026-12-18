<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import StatTile from '@cscro8/ui/Components/UI/StatTile.vue';
import OrbitCircles from '@cscro8/ui/Components/UI/OrbitCircles.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';

defineOptions({ layout: AppLayout });

/**
 * The home page as a command center: a welcome banner with the quick actions,
 * the day's earnings and the period's, the last 14 collection days as bars, how
 * the period splits across funds, the latest receipts, and the modules below.
 */
const props = defineProps({
    cards: { type: Array, required: true },
    actions: { type: Array, required: true },
    figures: { type: Object, required: true },
    canOpenReceipts: { type: Boolean, default: false },
    orNotice: { type: Object, default: null },
    backupAlerts: { type: Array, default: () => [] },
});

const user = usePage().props.auth.user;

const now = ref(new Date());
let clock;
onMounted(() => (clock = window.setInterval(() => (now.value = new Date()), 30000)));
onBeforeUnmount(() => window.clearInterval(clock));

const refreshing = ref(false);
const refresh = () => {
    refreshing.value = true;
    router.reload({ only: ['figures'], onFinish: () => (refreshing.value = false) });
};

const peso = (n) => `₱ ${Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const day = (iso, opts = { month: 'short', day: 'numeric' }) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-US', opts);

const today = computed(() => props.figures.today);
const period = computed(() => props.figures.period);

// Against the collection day before today: a plain sentence, no arrows to decode.
const versus = computed(() => {
    const before = today.value.previous;
    if (!before) return 'No earlier collections yet';
    if (!before.total) return `vs ${day(before.date)}`;
    const pct = Math.round(((today.value.total - before.total) / before.total) * 100);
    return `${pct > 0 ? '+' : ''}${pct}% vs ${day(before.date)} (${peso(before.total)})`;
});

const peak = computed(() => Math.max(1, ...props.figures.trend.map((d) => d.total)));
const fundTotal = computed(() => props.figures.funds.reduce((s, f) => s + f.total, 0) || 1);
const trendSummary = computed(() => `Collections for the last ${props.figures.trend.length} collection days, from ${peso(Math.min(...props.figures.trend.map((d) => d.total)))} to ${peso(Math.max(...props.figures.trend.map((d) => d.total)))} a day.`);
</script>

<template>
    <Head title="Dashboard" />

    <Alert v-for="a in backupAlerts" :key="a.title" :tone="a.level" :title="a.title" class="mb-4">{{ a.message }} <Link href="/backup/automated" class="font-medium underline">Open Automated Backups</Link></Alert>
    <Alert v-if="orNotice" :tone="orNotice.level" :title="orNotice.title" class="mb-4">{{ orNotice.text }}</Alert>

    <section class="relative mb-4 overflow-hidden rounded-lg bg-csc-blue px-6 py-6 text-white">
        <OrbitCircles />
        <div class="relative z-10 flex flex-col gap-5 lg:flex-row lg:items-end lg:gap-6">
            <div class="min-w-0 flex-1">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-semibold">
                    <Icon name="shield" size="sm" />
                    {{ user.role_label }}
                </span>
                <h1 class="mt-2 text-xl font-semibold sm:text-2xl">Welcome back, {{ user.greeting || user.name }}!</h1>
                <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-white/80">
                    <Icon name="calendar" size="sm" />
                    {{ now.toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }) }}
                    <span aria-hidden="true">·</span>
                    <Icon name="clock" size="sm" />
                    {{ now.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' }) }}
                </p>
                <p class="mt-2 flex flex-wrap items-center gap-2 text-xs text-white/80">
                    Unified Receipts and Reporting System
                    <button type="button" class="inline-flex items-center gap-1 rounded-md border border-white/30 px-2 py-0.5 font-medium text-white transition-colors hover:bg-white/15 focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring-on-dark disabled:opacity-60" :disabled="refreshing" @click="refresh">
                        <Icon name="refresh" size="sm" :class="{ 'motion-safe:animate-spin': refreshing }" />
                        Refresh
                    </button>
                </p>
            </div>
            <nav v-if="actions.length" aria-label="Quick actions" class="shrink-0">
                <ul class="grid grid-cols-3 gap-2 sm:grid-cols-5 lg:flex">
                    <li v-for="a in actions" :key="a.href" class="min-w-0">
                        <Link :href="a.href" class="group flex w-full flex-col items-center gap-1.5 rounded-md text-center text-xs leading-tight focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring-on-dark lg:w-[4.75rem]">
                            <span class="flex h-11 w-11 items-center justify-center rounded-full border border-white/25 bg-white/15 transition-colors group-hover:bg-white/25"><Icon :name="a.icon" /></span>
                            {{ a.label }}
                        </Link>
                    </li>
                </ul>
            </nav>
        </div>
    </section>

    <div class="space-y-4">
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatTile label="Today's earnings" :value="peso(today.total)" icon="chartBar" tone="success">{{ versus }}</StatTile>
            <StatTile :label="`This period · ${day(period.from)} – ${day(period.to)}`" :value="peso(period.total)" icon="calendar" tone="primary">{{ period.receipts.toLocaleString('en-PH') }} receipts</StatTile>
            <StatTile label="Receipts today" :value="today.receipts.toLocaleString('en-PH')" icon="documentText" tone="info">{{ day(today.date, { weekday: 'long', month: 'long', day: 'numeric' }) }}</StatTile>
            <StatTile label="Cancelled today" :value="today.cancelled.toLocaleString('en-PH')" icon="trash" :tone="today.cancelled ? 'warning' : 'info'">{{ today.cancelled ? 'Not counted in earnings' : 'None' }}</StatTile>
        </div>

        <div class="grid gap-4 xl:grid-cols-3">
            <Card class="xl:col-span-2" title="Daily earnings" description="The last 14 collection days" icon="chartBar">
                <template v-if="figures.trend.length">
                    <div class="flex h-48 items-end gap-1.5 border-b border-border sm:gap-2" role="img" :aria-label="trendSummary">
                        <div v-for="d in figures.trend" :key="d.date" class="group relative flex h-full min-w-0 flex-1 flex-col justify-end" :title="`${day(d.date)}: ${peso(d.total)} · ${d.receipts} receipts`">
                            <span class="pointer-events-none absolute -top-1 left-1/2 hidden -translate-x-1/2 -translate-y-full whitespace-nowrap rounded bg-text px-2 py-1 text-xs text-surface group-hover:block">{{ day(d.date) }} · {{ peso(d.total) }}</span>
                            <div class="w-full rounded-t-sm transition-colors" :class="d.date === today.date ? 'bg-success' : 'bg-csc-blue-light group-hover:bg-primary'" :style="{ height: `${Math.max(3, (d.total / peak) * 100)}%` }" />
                        </div>
                    </div>
                    <div class="mt-1 flex gap-1.5 sm:gap-2" aria-hidden="true">
                        <span v-for="d in figures.trend" :key="d.date" class="min-w-0 flex-1 truncate text-center text-[10px] text-text-muted">{{ day(d.date, { month: 'numeric', day: 'numeric' }) }}</span>
                    </div>
                    <details class="mt-2 text-xs">
                        <summary class="cursor-pointer text-link hover:underline">View as table</summary>
                        <table class="mt-2 w-full">
                            <thead class="text-left text-text-muted"><tr><th scope="col" class="py-1">Date</th><th scope="col" class="py-1 text-right">Receipts</th><th scope="col" class="py-1 text-right">Earnings</th></tr></thead>
                            <tbody class="divide-y divide-border">
                                <tr v-for="d in [...figures.trend].reverse()" :key="d.date"><td class="py-1">{{ day(d.date, { year: 'numeric', month: 'short', day: 'numeric' }) }}</td><td class="py-1 text-right tabular-nums">{{ d.receipts }}</td><td class="py-1 text-right tabular-nums">{{ peso(d.total) }}</td></tr>
                            </tbody>
                        </table>
                    </details>
                </template>
                <EmptyState v-else compact icon="chartBar" title="No collections yet" />
            </Card>

            <Card title="This period by fund" :description="`${day(period.from)} – ${day(period.to)}`" icon="database">
                <ul v-if="figures.funds.length" class="space-y-4">
                    <li v-for="f in figures.funds" :key="f.fund_no">
                        <div class="mb-1 flex items-baseline justify-between gap-2 text-sm">
                            <span class="min-w-0 truncate font-medium text-text" :title="f.name">{{ f.fund_no }} · {{ f.name }}</span>
                            <span class="shrink-0 tabular-nums text-text">{{ peso(f.total) }}</span>
                        </div>
                        <div class="h-2 overflow-hidden rounded-full bg-surface-muted" role="presentation"><div class="h-full rounded-full bg-csc-blue-light" :style="{ width: `${(f.total / fundTotal) * 100}%` }" /></div>
                        <div class="mt-0.5 text-right text-xs text-text-muted">{{ Math.round((f.total / fundTotal) * 100) }}%</div>
                    </li>
                </ul>
                <EmptyState v-else compact icon="database" title="Nothing collected this period" />
            </Card>
        </div>

        <Card v-if="canOpenReceipts" title="Latest receipts" icon="documentText">
            <template #actions><Link href="/or" class="text-sm text-link hover:underline">View all</Link></template>
            <ul v-if="figures.recent.length" class="divide-y divide-border">
                <li v-for="r in figures.recent" :key="r.id">
                    <Link :href="`/or/${r.id}`" class="flex items-center gap-3 py-2 text-sm hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring">
                        <span class="w-24 shrink-0 font-semibold tabular-nums text-text">{{ r.or_no }}</span>
                        <span class="min-w-0 flex-1 truncate text-text">{{ r.payor }}</span>
                        <Badge v-if="r.cancelled" tone="danger">Cancelled</Badge>
                        <span class="hidden w-20 shrink-0 text-xs text-text-muted sm:block">{{ day(r.date) }}</span>
                        <span class="w-28 shrink-0 text-right tabular-nums text-text" :class="{ 'line-through opacity-60': r.cancelled }">{{ peso(r.total) }}</span>
                    </Link>
                </li>
            </ul>
            <EmptyState v-else compact icon="documentText" title="No receipts yet" />
        </Card>

        <section v-for="card in cards" :key="card.group" :aria-label="card.group">
            <h2 class="mb-3 flex items-center gap-2 text-xs font-semibold tracking-wide text-text-muted uppercase"><Icon :name="card.icon" size="sm" />{{ card.group }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <Link v-for="item in card.items" :key="item.href" :href="item.href" class="group flex items-center gap-3 rounded-lg border border-border bg-surface p-3 transition-colors hover:border-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-info-bg text-primary" aria-hidden="true"><Icon :name="item.icon" size="sm" /></span>
                    <span class="min-w-0 truncate text-sm font-medium text-text group-hover:text-primary">{{ item.label }}</span>
                </Link>
            </div>
        </section>
    </div>
</template>
