<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import Combobox from '@cscro8/ui/Components/Forms/Combobox.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** Collection Analysis: totals, requests, copies and the services that account for them. */
const props = defineProps({
    filters: { type: Object, required: true },
    officeName: { type: String, default: '' },
    byOffice: { type: Boolean, default: false },
    presets: { type: Array, required: true },
    dataRange: { type: Object, required: true },
    funds: { type: Array, default: () => [] },
    modes: { type: Array, required: true },
    serviceOptions: { type: Array, default: () => [] },
    analysis: { type: Object, default: null },
    rows: { type: Object, default: null },
});

const form = ref({ ...props.filters });
const options = ref(props.serviceOptions);
watch(() => props.serviceOptions, (v) => (options.value = v));
watch(() => props.filters, (v) => (form.value = { ...v }));

const clean = (f) => Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '' && v != null));
const rangeError = computed(() => {
    const { from, to } = form.value;
    if (!from || !to) return 'Enter both the From and To dates.';
    if (from < '1900' || to < '1900') return 'Enter a valid date.';
    return from > to ? 'The From date cannot be later than the To date.' : null;
});

const analyze = () => !rangeError.value && router.get('/reports/collection-analysis', clean(form.value), { preserveScroll: true });
const usePreset = (p) => {
    form.value = { ...form.value, from: p.from, to: p.to };
    analyze();
};
// The service list depends on the other filters, so refresh just that list when they change.
const refreshServices = () => {
    if (rangeError.value) return;
    router.get('/reports/collection-analysis', clean({ ...form.value, service: '' }), {
        only: ['serviceOptions'], preserveState: true, preserveScroll: true, replace: true, preserveUrl: true,
        onSuccess: (page) => {
            options.value = page.props.serviceOptions;
            if (form.value.service && !options.value.includes(form.value.service)) form.value.service = '';
        },
    });
};

const money = (v) => '₱' + Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const count = (v) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 2 });
const k = computed(() => props.analysis?.kpis);
const empty = computed(() => props.analysis && props.analysis.kpis.lines === 0);
const csvUrl = computed(() => '/reports/collection-analysis/csv?' + new URLSearchParams(clean(props.filters)));
const modeOptions = computed(() => [{ value: '', label: 'All modes' }, ...props.modes]);
const fundOptions = computed(() => [{ value: '', label: 'All funds' }, ...props.funds.map((f) => ({ value: f.fund_no, label: `${f.fund_no} — ${f.fund_desc}` }))]);
const serviceSelect = computed(() => [{ value: '', label: 'All services' }, ...options.value.map((s) => ({ value: s, label: s }))]);

const compare = computed(() => {
    const c = props.analysis?.comparison;
    if (!c) return '';
    if (c.direction === 'same') return `Same as the preceding period (${c.from} to ${c.to})`;
    const pct = c.percent === null ? '' : ` (${Math.abs(c.percent)}%)`;
    return `${money(Math.abs(c.change))} ${c.direction}${pct} than ${c.from} to ${c.to}`;
});

const measure = ref('amount');
const measures = { amount: 'Collections', receipts: 'Requests', units: 'Copies' };
const bars = computed(() => {
    const t = props.analysis?.trend ?? [];
    const max = Math.max(0, ...t.map((r) => Number(r[measure.value] ?? 0)));
    return t.map((r) => ({ ...r, value: r[measure.value], pct: max > 0 ? Math.max(2, (Number(r[measure.value] ?? 0) / max) * 100) : 0 }));
});
const fmt = (v) => (v === null || v === undefined ? '—' : measure.value === 'amount' ? money(v) : count(v));

const print = () => window.print();
const showRows = ref(false);
const loadRows = (page = 1) => router.reload({ only: ['rows'], data: { ...clean(props.filters), page }, preserveScroll: true, preserveUrl: true });
const toggleRows = () => {
    showRows.value = !showRows.value;
    if (showRows.value && !props.rows) loadRows();
};
const rowsInfo = computed(() => {
    const r = props.rows;
    if (!r || !r.total) return '';
    const first = (r.page - 1) * r.size + 1;
    return `Showing ${first}–${Math.min(r.total, first + r.size - 1)} of ${count(r.total)} lines`;
});
watch(() => props.filters, () => (showRows.value = false));
</script>

<template>
    <Head title="Collection Analysis" />

    <PageHeader title="Collection Analysis" description="How much was collected, how many requests were received, and which services account for it." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Reports' }, { label: 'Collection Analysis' }]">
        <template #actions>
            <Button variant="outline" icon="printer" @click="print">Print</Button>
            <Button variant="outline" icon="download" :href="csvUrl" external>Export</Button>
        </template>
    </PageHeader>

    <p v-if="officeName" class="mb-3 text-sm text-text-muted">Office: <strong class="text-text">{{ officeName }}</strong></p>

    <Card class="mb-4 print:hidden">
        <div class="mb-3 flex flex-wrap gap-2">
            <button v-for="p in presets" :key="p.key" type="button" class="rounded-full border px-3 py-1 text-sm font-semibold transition" :class="form.from === p.from && form.to === p.to ? 'border-primary bg-primary text-white' : 'border-border hover:border-primary hover:text-primary'" @click="usePreset(p)">{{ p.label }}</button>
        </div>
        <form class="grid items-end gap-3 md:grid-cols-12" @submit.prevent="analyze">
            <div class="md:col-span-2"><label for="ca-from" class="block text-sm font-medium text-text">From</label><DatePicker id="ca-from" v-model="form.from" class="mt-1" required @update:model-value="refreshServices" /></div>
            <div class="md:col-span-2"><label for="ca-to" class="block text-sm font-medium text-text">To</label><DatePicker id="ca-to" v-model="form.to" class="mt-1" required @update:model-value="refreshServices" /></div>
            <div class="md:col-span-4"><label for="ca-service" class="block text-sm font-medium text-text">Service / Collection</label><Combobox id="ca-service" v-model="form.service" class="mt-1" :options="serviceSelect" /></div>
            <div class="md:col-span-2"><label for="ca-fund" class="block text-sm font-medium text-text">Fund</label><Combobox id="ca-fund" v-model="form.fund" class="mt-1" :options="fundOptions" @update:model-value="refreshServices" /></div>
            <div class="md:col-span-2"><Button type="submit" class="w-full" icon="search" :disabled="Boolean(rangeError)">Analyze</Button></div>
        </form>
        <p v-if="rangeError" class="mt-2 text-sm text-danger-fg" role="alert">{{ rangeError }}</p>
        <details class="mt-3">
            <summary class="cursor-pointer text-sm font-semibold">Advanced filters</summary>
            <div class="mt-2 grid gap-3 md:grid-cols-4">
                <div><label for="ca-mode" class="block text-sm font-medium text-text">Payment mode</label><Select id="ca-mode" v-model="form.mode" class="mt-1" :options="modeOptions" @update:model-value="refreshServices" /></div>
                <TextInput id="ca-code" v-model="form.code" label="Account code" placeholder="e.g. 613-04" @change="refreshServices" />
            </div>
        </details>
        <p class="mt-2 text-xs text-text-muted">
            <template v-if="dataRange.first">Receipts on record: {{ dataRange.first }} to {{ dataRange.last }}. </template>
            Cancelled and deleted receipts are excluded from every figure.
        </p>
    </Card>

    <EmptyState v-if="empty" title="No collection data found" description="Try adjusting the date range, service, fund or payment mode." />

    <template v-else-if="analysis">
        <Alert v-if="!analysis.reconciles" tone="warning" class="mb-4">The fund totals do not add up to the headline amount. Please report this to the system administrator.</Alert>

        <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Card title="Total collections">
                <div class="text-2xl font-extrabold text-primary">{{ money(k.amount) }}</div>
                <div class="mt-1 text-xs text-text-muted">{{ compare }}</div>
            </Card>
            <Card title="Requests"><div class="text-2xl font-extrabold">{{ count(k.receipts) }}</div><div class="mt-1 text-xs text-text-muted">Official receipts issued</div></Card>
            <Card title="Copies requested">
                <div class="text-2xl font-extrabold">{{ k.units === null ? 'Not determinable' : count(k.units) }}</div>
                <div class="mt-1 text-xs text-text-muted">Derived from each account code’s unit fee</div>
                <div v-if="!k.units_complete" class="mt-1 text-xs text-warning-fg">{{ k.units_unknown_lines }} receipt line(s) have no unit fee on record, so their copies are not counted. Their pesos are.</div>
            </Card>
            <Card title="Average per request">
                <div class="text-2xl font-extrabold">{{ k.avg_per_receipt === null ? '—' : money(k.avg_per_receipt) }}</div>
                <div class="mt-1 text-xs text-text-muted">{{ k.avg_per_receipt === null ? 'No requests in this period' : 'Collections ÷ requests' }}</div>
            </Card>
        </div>

        <Card class="mb-4" :title="`Collection trend (by ${analysis.grain})`">
            <template #actions>
                <div class="inline-flex overflow-hidden rounded-md border border-border print:hidden" role="group" aria-label="Chart measure">
                    <button v-for="(label, key) in measures" :key="key" type="button" class="px-3 py-1 text-sm" :class="measure === key ? 'bg-primary text-white' : 'hover:bg-surface-muted'" :aria-pressed="measure === key" @click="measure = key">{{ label }}</button>
                </div>
            </template>
            <div class="flex h-56 items-end gap-1 overflow-x-auto border-b border-border pb-1" role="img" :aria-label="`Collection trend chart of ${measures[measure]}`">
                <div v-for="b in bars" :key="b.bucket" class="group flex h-full min-w-[1.25rem] flex-1 flex-col justify-end" :title="`${b.label}: ${fmt(b.value)}`">
                    <div class="w-full rounded-t bg-primary/80 group-hover:bg-primary" :style="{ height: b.pct + '%' }"></div>
                </div>
            </div>
            <details class="mt-3">
                <summary class="cursor-pointer text-sm text-text-muted">View the chart as a table</summary>
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">Period</th><th class="p-2 text-right">Requests</th><th class="p-2 text-right">Copies</th><th class="p-2 text-right">Collections</th></tr></thead>
                        <tbody>
                            <tr v-for="t in analysis.trend" :key="t.bucket" class="border-b border-border/50"><td class="p-2">{{ t.label }}</td><td class="p-2 text-right">{{ count(t.receipts) }}</td><td class="p-2 text-right">{{ t.units === null ? '—' : count(t.units) }}</td><td class="p-2 text-right">{{ money(t.amount) }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </details>
        </Card>

        <div class="mb-4 grid gap-4 lg:grid-cols-2">
            <Card title="Services — requests, copies and collections">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">Service</th><th class="p-2 text-right">Requests</th><th class="p-2 text-right">Copies</th><th class="p-2 text-right">Collections</th></tr></thead>
                        <tbody>
                            <tr v-for="s in analysis.services" :key="s.grp_key" class="border-b border-border/50">
                                <td class="p-2">{{ s.grp_key }}<div class="mt-1 h-1.5 rounded-full bg-surface-muted"><div class="h-full rounded-full bg-primary" :style="{ width: s.bar + '%' }"></div></div></td>
                                <td class="p-2 text-right">{{ count(s.receipts) }}</td><td class="p-2 text-right">{{ s.units === null ? '—' : count(s.units) }}</td><td class="p-2 text-right">{{ money(s.amount) }}</td>
                            </tr>
                            <tr v-if="!analysis.services.length"><td colspan="4" class="p-3 text-center text-text-muted">No services match these filters.</td></tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-2 text-xs text-text-muted">
                    {{ analysis.services.length >= 15 ? 'Showing the 15 services with the highest collections. Narrow the filters to see others.' : '' }}
                    <template v-if="analysis.top_requested">Most requested: {{ analysis.top_requested.grp_key }} ({{ count(analysis.top_requested.receipts) }}).</template>
                </p>
            </Card>

            <div class="space-y-4">
                <Card title="Collections by fund">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">Fund</th><th class="p-2 text-right">Requests</th><th class="p-2 text-right">Collections</th><th class="p-2 text-right">Share</th></tr></thead>
                        <tbody><tr v-for="f in analysis.funds" :key="f.grp_key" class="border-b border-border/50"><td class="p-2">{{ f.grp_key }} — {{ f.grp_name }}</td><td class="p-2 text-right">{{ count(f.receipts) }}</td><td class="p-2 text-right">{{ money(f.amount) }}</td><td class="p-2 text-right">{{ f.share }}%</td></tr></tbody>
                    </table>
                </Card>
                <Card title="Collections by payment mode">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">Mode</th><th class="p-2 text-right">Receipts</th><th class="p-2 text-right">Collections</th><th class="p-2 text-right">Share</th></tr></thead>
                        <tbody><tr v-for="m in analysis.modes" :key="m.grp_key" class="border-b border-border/50"><td class="p-2">{{ m.grp_name }}</td><td class="p-2 text-right">{{ count(m.receipts) }}</td><td class="p-2 text-right">{{ money(m.amount) }}</td><td class="p-2 text-right">{{ m.share }}%</td></tr></tbody>
                    </table>
                </Card>
            </div>
        </div>

        <Card title="Transactions behind these figures" class="print:hidden">
            <template #actions><Button variant="outline" @click="toggleRows">{{ showRows ? 'Hide transactions' : 'Show transactions' }}</Button></template>
            <div v-if="showRows">
                <p v-if="!rows" class="text-sm text-text-muted">Loading…</p>
                <template v-else>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">OR No.</th><th v-if="byOffice" class="p-2">Office</th><th class="p-2">Date</th><th class="p-2">Payor</th><th class="p-2">Service</th><th class="p-2">As recorded</th><th class="p-2">Fund</th><th class="p-2">Mode</th><th class="p-2 text-right">Copies</th><th class="p-2 text-right">Amount</th></tr></thead>
                            <tbody>
                                <tr v-for="(r, i) in rows.data" :key="i" class="border-b border-border/50">
                                    <td class="p-2"><a :href="`/or?search=${r.or_no}`" class="text-link">{{ r.or_no }}</a></td><td v-if="byOffice" class="p-2">{{ r.office }}</td><td class="p-2">{{ r.or_date }}</td><td class="p-2">{{ r.payor }}</td><td class="p-2">{{ r.service }}</td><td class="p-2 text-text-muted">{{ r.descript_raw }}</td><td class="p-2">{{ r.fund_no }}</td><td class="p-2">{{ r.mode }}</td><td class="p-2 text-right">{{ r.units === null ? '—' : count(r.units) }}</td><td class="p-2 text-right">{{ money(r.amount) }}</td>
                                </tr>
                                <tr v-if="!rows.data.length"><td :colspan="byOffice ? 10 : 9" class="p-3 text-center text-text-muted">No transactions for these filters.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3 flex items-center justify-between text-sm text-text-muted">
                        <span>{{ rowsInfo }}</span>
                        <span class="flex gap-2">
                            <Button variant="outline" :disabled="rows.page <= 1" @click="loadRows(rows.page - 1)">Previous</Button>
                            <Button variant="outline" :disabled="rows.page * rows.size >= rows.total" @click="loadRows(rows.page + 1)">Next</Button>
                        </span>
                    </div>
                </template>
            </div>
        </Card>
    </template>
</template>
