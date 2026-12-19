<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Deferred, Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import CollectionTrend from '@/Components/Dashboard/CollectionTrend.vue';
import FigureCard from '@/Components/Dashboard/FigureCard.vue';
import ModuleDirectory from '@/Components/Dashboard/ModuleDirectory.vue';
import NoticeBar from '@/Components/Dashboard/NoticeBar.vue';
import ShareTable from '@/Components/Dashboard/ShareTable.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import OrbitCircles from '@cscro8/ui/Components/UI/OrbitCircles.vue';
import Skeleton from '@cscro8/ui/Components/UI/Skeleton.vue';

defineOptions({ layout: AppLayout });

/**
 * The home page, laid out as the previous system's dashboard: who, where and
 * which period; notices; four headline figures; then the trend and shortcuts,
 * where the money came from, and the latest receipts. The module links close it.
 */
const props = defineProps({
    office: { type: String, default: '' },
    figures: { type: Object, required: true },
    /** Arrives after the page; absent until then, and when it could not be read. */
    panels: { type: Object, default: undefined },
    notices: { type: Array, default: () => [] },
    primaryAction: { type: Object, default: null },
    actions: { type: Array, required: true },
    links: { type: Object, required: true },
    administration: { type: Object, default: null },
    modules: { type: Array, required: true },
});

const user = usePage().props.auth.user;
const canIssue = computed(() => props.primaryAction?.href === '/or/create');

const now = ref(new Date());
let clock;
// Alt+I issues a receipt, as it did in the previous system.
const hotkey = (event) => {
    if (!canIssue.value || !event.altKey || event.ctrlKey || event.metaKey || event.code !== 'KeyI') return;
    event.preventDefault();
    router.visit(props.primaryAction.href);
};
onMounted(() => {
    clock = window.setInterval(() => (now.value = new Date()), 30000);
    window.addEventListener('keydown', hotkey);
});
onBeforeUnmount(() => {
    window.clearInterval(clock);
    window.removeEventListener('keydown', hotkey);
});

const greeting = computed(() => (now.value.getHours() < 12 ? 'Good morning' : now.value.getHours() < 18 ? 'Good afternoon' : 'Good evening'));

const refreshing = ref(false);
const refresh = (only) => {
    refreshing.value = true;
    router.reload({ only, onFinish: () => (refreshing.value = false) });
};

const peso = (n) => `₱${Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const count = (n) => Number(n).toLocaleString('en-PH');
const day = (iso) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });

const today = computed(() => props.figures.today);
const period = computed(() => props.figures.period);
const deposits = computed(() => props.figures.deposits);
const span = computed(() => `${day(period.value.from)} – ${day(period.value.to)}`);

const measure = ref('amount');
const measures = { amount: 'Collections', receipts: 'Receipts' };
const grains = { day: 'by day', week: 'by week', month: 'by month' };
const shares = [
    { key: 'funds', title: 'Collections by fund', heading: 'Fund', icon: 'database' },
    { key: 'modes', title: 'Collections by payment mode', heading: 'Mode', icon: 'tag' },
];
const counts = computed(() => [
    ['URRS accounts', props.administration.accounts],
    ['Offices on record', props.administration.offices],
    ['Funds configured', props.administration.funds],
    ['Account codes', props.administration.account_codes],
]);
</script>

<template>
    <Head title="Dashboard" />

    <div class="space-y-4">
        <section class="relative overflow-hidden rounded-xl bg-csc-blue px-6 py-6 text-white" aria-labelledby="dashboard-hello">
            <OrbitCircles />
            <div class="relative z-10 flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                <div class="min-w-0">
                    <h1 id="dashboard-hello" class="text-xl font-semibold sm:text-2xl">{{ greeting }}, {{ user.greeting || user.name }}</h1>
                    <p class="mt-1 text-sm text-white/80">Unified Receipts and Reporting System · {{ user.role_label }}</p>
                    <ul class="mt-3 flex flex-wrap gap-2 text-xs font-medium">
                        <li v-if="office" class="inline-flex items-center gap-1.5 rounded-full border border-white/25 bg-white/10 px-3 py-1"><Icon name="building" size="sm" /><span class="sr-only">Office:</span>{{ office }}</li>
                        <li class="inline-flex items-center gap-1.5 rounded-full border border-white/25 bg-white/10 px-3 py-1"><Icon name="calendar" size="sm" /><span class="sr-only">Current reporting period:</span>{{ span }}</li>
                        <li class="inline-flex items-center gap-1.5 rounded-full border border-white/25 bg-white/10 px-3 py-1"><Icon name="clock" size="sm" /><span class="sr-only">Now:</span>{{ now.toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric' }) }}, {{ now.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' }) }}</li>
                    </ul>
                </div>
                <div class="flex shrink-0 flex-wrap items-center gap-2 print:hidden">
                    <button type="button" class="inline-flex min-h-11 items-center gap-2 rounded-md border border-white/30 px-4 text-sm font-medium transition-colors hover:bg-white/15 focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring-on-dark disabled:opacity-60" :disabled="refreshing" @click="refresh(['figures', 'panels', 'notices'])">
                        <Icon name="refresh" size="sm" :class="{ 'motion-safe:animate-spin': refreshing }" />
                        Refresh
                    </button>
                    <Link v-if="primaryAction" :href="primaryAction.href" :title="canIssue ? `${primaryAction.label} (Alt+I)` : undefined" :aria-keyshortcuts="canIssue ? 'Alt+I' : undefined" class="inline-flex min-h-11 items-center gap-2 rounded-md bg-white px-5 text-sm font-semibold text-csc-blue transition-colors hover:bg-white/90 focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring-on-dark focus-visible:ring-offset-2 focus-visible:ring-offset-csc-blue">
                        <Icon :name="primaryAction.icon" size="sm" />
                        {{ primaryAction.label }}
                    </Link>
                </div>
            </div>
        </section>

        <section v-if="notices.length" class="space-y-2" aria-label="Notices">
            <NoticeBar v-for="n in notices" :key="n.title" :notice="n" />
        </section>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <FigureCard label="Today" :value="today.total" money icon="calendar" tone="warning" :href="links.daily">
                <span v-if="today.receipts" class="text-sm"><strong class="font-semibold">{{ count(today.receipts) }}</strong> receipt{{ today.receipts === 1 ? '' : 's' }} issued today</span>
                <span v-else class="text-sm">No receipts issued today yet</span>
                <span v-if="today.cancelled">· {{ count(today.cancelled) }} cancelled</span>
            </FigureCard>
            <FigureCard label="Receipts issued" :value="period.receipts" icon="documentText" tone="success" :href="links.receipts">
                <span v-if="period.cancelled">{{ count(period.cancelled) }} cancelled this period</span>
                <span v-else>{{ period.receipts ? 'None cancelled this period' : 'None issued in this period yet' }}</span>
            </FigureCard>
            <FigureCard label="Collections this period" :value="period.total" money icon="chartBar" :href="links.analysis">
                <span v-if="period.receipts">{{ count(period.receipts) }} receipt{{ period.receipts === 1 ? '' : 's' }} · {{ peso(period.average) }} average</span>
                <span v-else>No collections in this period yet</span>
            </FigureCard>
            <FigureCard v-if="deposits" label="Deposits this period" :value="deposits.total" money icon="buildingLibrary" tone="danger" :href="`/deposits?from=${period.from}&to=${period.to}`">
                <span v-if="deposits.status === 'balanced'" class="inline-flex items-center gap-1"><Icon name="check" size="sm" />Balanced against collections</span>
                <span v-else>{{ deposits.status === 'over' ? 'Over' : 'Under' }} by {{ peso(Math.abs(deposits.variance)) }}</span>
            </FigureCard>
            <FigureCard v-else label="Average per receipt" :value="period.average" money icon="scale" tone="danger">Collections divided by receipts issued</FigureCard>
        </div>

        <div class="grid gap-4 xl:grid-cols-3">
            <Card class="min-w-0 xl:col-span-2" :title="`Collection trend${panels ? ` (${grains[panels.grain]})` : ''}`" :description="`${span} · ${peso(period.total)}`" icon="chartBar">
                <template #actions>
                    <div class="inline-flex rounded-full bg-surface-muted p-1 print:hidden" role="group" aria-label="Chart measure">
                        <button v-for="(label, key) in measures" :key="key" type="button" class="rounded-full px-3 py-1 text-xs font-semibold transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring" :class="measure === key ? 'bg-primary text-white' : 'text-text-muted hover:text-text'" :aria-pressed="measure === key" @click="measure = key">{{ label }}</button>
                    </div>
                </template>
                <Deferred data="panels">
                    <template #fallback><div role="status" aria-label="Loading the collection trend"><Skeleton class="h-64 w-full" /></div></template>
                    <template #rescue>
                        <div role="alert" class="py-8 text-center text-sm text-text-muted">
                            <p class="font-semibold text-text">Unable to load the collection trend</p>
                            <p class="mt-1 mb-3">The figures above are not affected.</p>
                            <Button size="sm" variant="outline" :loading="refreshing" @click="refresh(['panels'])">Retry</Button>
                        </div>
                    </template>
                    <CollectionTrend v-if="panels.trend.length" :trend="panels.trend" :measure="measure" />
                    <EmptyState v-else compact icon="chartBar" title="No collections recorded in this period yet" />
                </Deferred>
            </Card>

            <Card title="Quick actions" icon="sparkles" class="print:hidden">
                <nav v-if="actions.length" aria-label="Quick actions">
                    <ul class="grid gap-2 sm:grid-cols-2 xl:grid-cols-1 2xl:grid-cols-2">
                        <li v-for="a in actions" :key="a.href">
                            <Link :href="a.href" class="group flex h-full min-h-11 items-center gap-3 rounded-lg border border-border px-3 py-1.5 text-sm font-medium text-text transition-colors hover:border-primary hover:text-link focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-info-bg text-link transition-colors group-hover:bg-primary group-hover:text-white" aria-hidden="true"><Icon :name="a.icon" size="sm" /></span>
                                {{ a.label }}
                            </Link>
                        </li>
                    </ul>
                </nav>
                <p v-else class="text-sm text-text-muted">No modules are open to this account yet. Please contact your administrator.</p>
            </Card>
        </div>

        <div class="grid gap-4 xl:grid-cols-2">
            <Card v-for="s in shares" :key="s.key" class="min-w-0" :title="s.title" :icon="s.icon">
                <Deferred data="panels">
                    <template #fallback><div role="status" :aria-label="`Loading ${s.title.toLowerCase()}`" class="space-y-2"><Skeleton v-for="i in 3" :key="i" class="h-7 w-full" /></div></template>
                    <template #rescue><p class="text-sm text-text-muted">Unable to load this panel. Use Retry above.</p></template>
                    <ShareTable v-if="panels[s.key].length" :heading="s.heading" :rows="panels[s.key]" />
                    <EmptyState v-else compact :icon="s.icon" title="No collections in this period" />
                </Deferred>
            </Card>
        </div>

        <div v-if="links.receipts || administration" class="grid gap-4 xl:grid-cols-3">
            <Card v-if="links.receipts" class="min-w-0" :class="administration ? 'xl:col-span-2' : 'xl:col-span-3'" title="Recent receipts" icon="documentText">
                <template #actions><Link :href="links.receipts" class="text-sm text-link hover:underline print:hidden">View all</Link></template>
                <Deferred data="panels">
                    <template #fallback><div role="status" aria-label="Loading recent receipts" class="space-y-2"><Skeleton v-for="i in 5" :key="i" class="h-7 w-full" /></div></template>
                    <template #rescue><p class="text-sm text-text-muted">Unable to load this panel. Use Retry above.</p></template>
                    <div v-if="panels.recent?.length" class="overflow-x-auto">
                        <table class="data-table" data-density="compact">
                            <thead><tr><th scope="col" class="whitespace-nowrap">OR No.</th><th scope="col">Date</th><th scope="col">Payor</th><th scope="col">Fund</th><th scope="col" class="text-right">Amount</th></tr></thead>
                            <tbody>
                                <tr v-for="r in panels.recent" :key="r.id">
                                    <td class="whitespace-nowrap"><Link :href="`/or/${r.id}`" class="font-semibold text-link tabular-nums hover:underline">{{ r.or_no }}</Link></td>
                                    <td class="whitespace-nowrap">{{ day(r.date) }}</td>
                                    <td class="min-w-40">{{ r.payor }} <Badge v-if="r.cancelled" tone="danger">Cancelled</Badge></td>
                                    <td><Badge>{{ r.fund_no }}</Badge></td>
                                    <td class="text-right whitespace-nowrap tabular-nums" :class="{ 'line-through opacity-60': r.cancelled }">{{ peso(r.total) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <EmptyState v-else compact icon="documentText" title="No receipts issued yet" />
                </Deferred>
            </Card>

            <Card v-if="administration" :class="{ 'xl:col-span-3': !links.receipts }" title="Administration" icon="shield">
                <template #actions><Link href="/officers" class="text-sm text-link hover:underline print:hidden">Manage officers</Link></template>
                <dl class="divide-y divide-border text-sm">
                    <div v-for="[label, n] in counts" :key="label" class="flex items-baseline justify-between gap-3 py-2.5">
                        <dt class="text-text-muted">{{ label }}</dt>
                        <dd class="font-semibold text-text tabular-nums">{{ count(n) }}</dd>
                    </div>
                </dl>
            </Card>
        </div>

        <ModuleDirectory v-if="modules.length" :groups="modules" class="print:hidden" />
    </div>
</template>
