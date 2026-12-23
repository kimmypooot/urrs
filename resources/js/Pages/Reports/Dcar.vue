<script setup>
import SignedBy from '@/Components/Reports/SignedBy.vue';
import { signedBy } from '@/Utils/signedBy';
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import SaveOfficeNotice from '@/Components/SaveOfficeNotice.vue';
import { useSaveOffice } from '@/Composables/useSaveOffice';
import { useAuthorization } from '@/Composables/useAuthorization';
import { useReportPrint } from '@/Composables/useReportPrint';

defineOptions({ layout: AppLayout });

const { can } = useAuthorization();
const { mustChoose, withOffice } = useSaveOffice();

const { print } = useReportPrint('A4 portrait', '1in 10mm');

/**
 * Daily Collection Accountability Report: per fund, the system's recorded total
 * against the cashier's physical count (bills and coins, checks, money orders,
 * EFT, LDDAP). The totals shown here are for convenience; the server recomputes
 * from the quantities on save, and the PDF is built from them too.
 */
const props = defineProps({
    date: { type: String, required: true },
    funds: { type: Array, required: true },
    saved: { type: Object, required: true },
    report: { type: Object, default: null },
    remarks: { type: Array, required: true },
    signatories: { type: Object, required: true },
    denoms: { type: Object, required: true },
    agency: { type: String, required: true },
});

const NON_CASH = [['check', 'Checks'], ['mo', 'Money Orders'], ['eft', 'EFT'], ['lddap', 'LDDAP']];

const day = ref(props.date);
const view = () => router.get('/reports/dcar', { date: day.value });

// One entry per fund; a saved count fills it in, otherwise it starts blank.
const blank = (fundNo) => {
    const s = props.saved[fundNo] ?? {};
    const row = {};
    for (const col of Object.keys(props.denoms)) row[col] = s[col] > 0 ? Number(s[col]) : '';
    for (const [k] of NON_CASH) {
        row[`${k}_count`] = s[`${k}_count`] > 0 ? Number(s[`${k}_count`]) : '';
        row[`${k}_amount`] = s[`${k}_amount`] > 0 ? Number(s[`${k}_amount`]) : '';
    }
    return row;
};
const form = useForm({
    date: props.date,
    counts: Object.fromEntries(props.funds.map((f) => [f.fund_no, blank(f.fund_no)])),
    remarks: props.report?.remarks ?? '',
});

const n = (v) => (Number.isFinite(parseFloat(v)) ? Math.max(0, parseFloat(v)) : 0);
const money = (v) => Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const classify = (counted, recorded) => {
    const diff = Math.round((counted - recorded) * 100) / 100;
    return Math.abs(diff) < 0.005 ? { diff: 0, status: 'BALANCED' } : { diff, status: diff > 0 ? 'OVER' : 'SHORT' };
};
const tone = { BALANCED: 'success', OVER: 'warning', SHORT: 'danger' };
const signed = (d) => (d === 0 ? '' : `${d > 0 ? '+' : '-'}₱${money(Math.abs(d))}`);

const rows = computed(() => props.funds.map((f) => {
    const c = form.counts[f.fund_no];
    const cash = Object.entries(props.denoms).reduce((sum, [col, v]) => sum + Math.floor(n(c[col])) * v, 0);
    const nonCash = NON_CASH.reduce((sum, [k]) => sum + n(c[`${k}_amount`]), 0);
    const counted = cash + nonCash;
    return { ...f, cash, nonCash, counted, ...classify(counted, f.total_recorded) };
}));
const grand = computed(() => {
    const recorded = rows.value.reduce((s, r) => s + r.total_recorded, 0);
    const counted = rows.value.reduce((s, r) => s + r.counted, 0);
    return { recorded, counted, ...classify(counted, recorded) };
});

const save = () => form.transform(withOffice).post('/reports/dcar', { preserveScroll: true });

// The PDF takes the same counts in the query string, so it can be opened before saving.
const pdf = () => {
    const query = new URLSearchParams({ date: props.date });
    for (const [fund, row] of Object.entries(form.counts)) {
        for (const [k, v] of Object.entries(row)) if (n(v) > 0) query.set(`counts[${fund}][${k}]`, v);
    }
    if (form.remarks) query.set('remarks', form.remarks);
    window.open(`/reports/dcar/pdf?${query}${signedBy()}`, '_blank', 'noopener');
};

const longDate = (iso) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
</script>

<template>
    <PageHeader title="Daily Collection Accountability Report (DCAR)" description="What the system recorded per fund against what was physically counted."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Reports' }, { label: 'DCAR' }]">
        <template #actions>
            <Button v-if="funds.length" variant="secondary" icon="printer" class="mr-2" @click="print">Print Preview</Button>
            <Button variant="danger" icon="documentText" @click="pdf">Download PDF</Button>
        </template>
    </PageHeader>

    <SignedBy />

    <Card class="mb-4">
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="view">
            <div>
                <label for="dcar-date" class="mb-1 block text-xs font-medium text-text-muted">Collection Date</label>
                <DatePicker id="dcar-date" v-model="day" type="date" required />
            </div>
            <Button type="submit" icon="search">View</Button>
            <Badge v-if="report" tone="info">Saved report loaded</Badge>
        </form>
        <p class="mt-2 text-xs text-text-muted">Every fund with receipts on this date loads automatically.</p>
    </Card>

    <Alert v-if="!funds.length" tone="info">No collections were recorded for {{ longDate(date) }}.</Alert>

    <template v-else>
        <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <Card><div class="text-xs text-text-muted">Total Recorded</div><div class="text-xl font-semibold">₱ {{ money(grand.recorded) }}</div></Card>
            <Card><div class="text-xs text-text-muted">Total Counted</div><div class="text-xl font-semibold">₱ {{ money(grand.counted) }}</div></Card>
            <Card><div class="text-xs text-text-muted">Difference</div><div class="text-xl font-semibold">₱ {{ money(Math.abs(grand.diff)) }}</div></Card>
            <Card>
                <div class="text-xs text-text-muted">Overall Accountability Status</div>
                <Badge :tone="tone[grand.status]" class="mt-1 text-base">{{ grand.status }}<template v-if="grand.diff"> {{ signed(grand.diff) }}</template></Badge>
            </Card>
        </div>

        <form @submit.prevent="save">
            <Card v-for="r in rows" :key="r.fund_no" class="mb-4" :title="`Fund ${r.fund_no} — ${r.fund_desc}`">
                <template #actions><Badge :tone="tone[r.status]">{{ r.status }}<template v-if="r.diff"> {{ signed(r.diff) }}</template></Badge></template>

                <div class="grid gap-6 lg:grid-cols-3">
                    <div>
                        <h4 class="mb-1 text-xs font-semibold uppercase text-text-muted">System (read-only)</h4>
                        <table class="w-full text-sm">
                            <tr><td>OR From</td><td class="text-right tabular-nums">{{ r.or_from }}</td></tr>
                            <tr><td>OR To</td><td class="text-right tabular-nums">{{ r.or_to }}</td></tr>
                            <tr><td>Total ORs</td><td class="text-right tabular-nums">{{ r.or_count }}</td></tr>
                            <tr class="font-semibold"><td>System Collections</td><td class="text-right tabular-nums">₱ {{ money(r.total_recorded) }}</td></tr>
                            <tr class="font-semibold"><td>Actual Counted</td><td class="text-right tabular-nums">₱ {{ money(r.counted) }}</td></tr>
                        </table>
                    </div>

                    <div>
                        <h4 class="mb-1 text-xs font-semibold uppercase text-text-muted">Cash count</h4>
                        <table class="w-full text-sm">
                            <thead><tr class="text-xs text-text-muted"><th class="text-left">Denom</th><th>Qty</th><th class="text-right">Amount</th></tr></thead>
                            <tbody>
                                <tr v-for="(value, col) in denoms" :key="col">
                                    <td>{{ money(value) }}</td>
                                    <td class="px-2 py-0.5">
                                        <input v-model="form.counts[r.fund_no][col]" type="number" min="0" step="1" inputmode="numeric" placeholder="0" class="form-control w-full px-2 py-1 text-center" :aria-label="`${money(value)} pieces`">
                                    </td>
                                    <td class="text-right tabular-nums">{{ money(Math.floor(n(form.counts[r.fund_no][col])) * value) }}</td>
                                </tr>
                            </tbody>
                            <tfoot><tr class="font-semibold"><td colspan="2" class="text-right">Total Cash</td><td class="text-right tabular-nums">₱ {{ money(r.cash) }}</td></tr></tfoot>
                        </table>
                    </div>

                    <div>
                        <h4 class="mb-1 text-xs font-semibold uppercase text-text-muted">Non-cash</h4>
                        <table class="w-full text-sm">
                            <thead><tr class="text-xs text-text-muted"><th class="text-left">Type</th><th>Count</th><th>Amount</th></tr></thead>
                            <tbody>
                                <tr v-for="[k, label] in NON_CASH" :key="k">
                                    <td>{{ label }}</td>
                                    <td class="px-1 py-0.5"><input v-model="form.counts[r.fund_no][`${k}_count`]" type="number" min="0" step="1" inputmode="numeric" placeholder="0" class="form-control w-full px-2 py-1 text-center" :aria-label="`${label} count`"></td>
                                    <td class="px-1 py-0.5"><input v-model="form.counts[r.fund_no][`${k}_amount`]" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0.00" class="form-control w-full px-2 py-1 text-right" :aria-label="`${label} amount`"></td>
                                </tr>
                            </tbody>
                            <tfoot><tr class="font-semibold"><td colspan="2" class="text-right">Total</td><td class="text-right tabular-nums">₱ {{ money(r.nonCash) }}</td></tr></tfoot>
                        </table>
                    </div>
                </div>
            </Card>

            <Card title="Grand Reconciliation — All Funds" class="mb-4">
                <table class="w-full text-sm">
                    <thead><tr class="text-xs text-text-muted"><th class="text-left">Fund</th><th class="text-right">System Recorded</th><th class="text-right">Actual Counted</th><th class="text-right">Difference</th><th class="text-center">Status</th></tr></thead>
                    <tbody>
                        <tr v-for="r in rows" :key="r.fund_no">
                            <td>{{ r.fund_no }} {{ r.fund_desc }}</td>
                            <td class="text-right tabular-nums">{{ money(r.total_recorded) }}</td>
                            <td class="text-right tabular-nums">{{ money(r.counted) }}</td>
                            <td class="text-right tabular-nums">{{ money(Math.abs(r.diff)) }}</td>
                            <td class="text-center"><Badge :tone="tone[r.status]">{{ r.status }}</Badge></td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="font-semibold">
                            <td>GRAND TOTAL</td>
                            <td class="text-right tabular-nums">₱ {{ money(grand.recorded) }}</td>
                            <td class="text-right tabular-nums">₱ {{ money(grand.counted) }}</td>
                            <td class="text-right tabular-nums">₱ {{ money(Math.abs(grand.diff)) }}</td>
                            <td class="text-center"><Badge :tone="tone[grand.status]">{{ grand.status }}</Badge></td>
                        </tr>
                    </tfoot>
                </table>
                <TextInput id="remarks" v-model="form.remarks" label="Remarks (optional)" maxlength="255" class="mt-3" placeholder="e.g. reason for variance, depositing officer notes…" :error="form.errors.remarks" />
            </Card>

            <Card v-if="remarks.length" title="Remarks from Collections & Deposits" class="mb-4">
                <p class="mb-2 text-xs text-text-muted">Printed with this report. Edit them in Collections &amp; Deposits.</p>
                <div v-for="c in remarks" :key="c.fund_no" class="mb-2 whitespace-pre-wrap text-sm">
                    <strong>Fund {{ c.fund_no }}<template v-if="c.fund_desc"> — {{ c.fund_desc }}</template></strong>
                    <template v-if="c.remark">{{ '\n' }}{{ c.remark }}</template>
                    <template v-for="note in c.deposit_notes" :key="note">{{ '\n' }}Deposit note: {{ note }}</template>
                </div>
            </Card>

            <Card title="Signatories" class="mb-4">
                <div class="grid grid-cols-2 gap-4 text-center">
                    <div><div class="text-xs text-text-muted">Prepared by:</div><div class="mt-3 font-semibold">{{ signatories.prepared.name }}</div><div class="text-xs text-text-muted">{{ signatories.prepared.designation }}</div></div>
                    <div><div class="text-xs text-text-muted">Approved by:</div><div class="mt-3 font-semibold">{{ signatories.approved.name }}</div><div class="text-xs text-text-muted">{{ signatories.approved.designation }}</div></div>
                </div>
            </Card>

            <SaveOfficeNotice v-if="can('reports.save')" />
            <div v-if="can('reports.save')" class="mb-8 flex items-center gap-3">
                <Button type="submit" icon="check" :loading="form.processing" :disabled="mustChoose">Save DCAR</Button>
                <span class="text-xs text-text-muted">Records this report for {{ longDate(date) }} and is written to the audit trail.</span>
            </div>
        </form>

        <div id="report-output" class="rpt rpt-dcar rpt-print-only">
            <div class="rpt-title">DAILY COLLECTION ACCOUNTABILITY REPORT</div>
            <div class="rpt-sub">Collection Date: {{ longDate(date) }}</div>
            <div class="rpt-sub">Agency : {{ agency }}</div>
            <div class="rpt-status" :class="`st-${grand.status}`">OVERALL ACCOUNTABILITY STATUS: {{ grand.status }}<template v-if="grand.diff"> {{ signed(grand.diff) }}</template></div>

            <template v-for="r in rows" :key="r.fund_no">
                <div class="rpt-sec">FUND {{ r.fund_no }} — {{ r.fund_desc }}  [{{ r.status }}<template v-if="r.diff"> {{ signed(r.diff) }}</template>]</div>
                <table class="rpt-table">
                    <tr>
                        <td>OR From / To</td><td style="text-align:right">{{ r.or_from || '—' }} to {{ r.or_to || '—' }}</td>
                        <td>Total ORs</td><td style="text-align:right">{{ r.or_count }}</td>
                    </tr>
                    <tr>
                        <td><b>System Collections</b></td><td style="text-align:right"><b>₱ {{ money(r.total_recorded) }}</b></td>
                        <td><b>Total Counted</b></td><td style="text-align:right"><b>₱ {{ money(r.counted) }}</b></td>
                    </tr>
                </table>
                <table class="rpt-table">
                    <tr><th>Denom</th><th style="text-align:center">Qty</th><th style="text-align:right">Amount</th></tr>
                    <tr v-for="(value, col) in denoms" :key="col">
                        <td>{{ money(value) }}</td>
                        <td style="text-align:center">{{ Math.floor(n(form.counts[r.fund_no][col])) }}</td>
                        <td style="text-align:right">{{ money(Math.floor(n(form.counts[r.fund_no][col])) * value) }}</td>
                    </tr>
                    <tr><td colspan="2" style="text-align:right"><b>Total Cash</b></td><td style="text-align:right"><b>₱ {{ money(r.cash) }}</b></td></tr>
                    <tr v-for="[k, label] in NON_CASH" :key="k">
                        <td>{{ label }}</td>
                        <td style="text-align:center">{{ Math.floor(n(form.counts[r.fund_no][`${k}_count`])) }}</td>
                        <td style="text-align:right">{{ money(n(form.counts[r.fund_no][`${k}_amount`])) }}</td>
                    </tr>
                    <tr><td colspan="2" style="text-align:right"><b>Total Non-Cash</b></td><td style="text-align:right"><b>₱ {{ money(r.nonCash) }}</b></td></tr>
                </table>
            </template>

            <div class="rpt-sec">GRAND RECONCILIATION</div>
            <table class="rpt-table">
                <thead><tr><th>Fund</th><th style="text-align:right">Recorded</th><th style="text-align:right">Counted</th><th style="text-align:center">Status</th></tr></thead>
                <tbody>
                    <tr v-for="r in rows" :key="r.fund_no">
                        <td>{{ r.fund_no }} — {{ r.fund_desc }}</td>
                        <td style="text-align:right">₱ {{ money(r.total_recorded) }}</td>
                        <td style="text-align:right">₱ {{ money(r.counted) }}</td>
                        <td style="text-align:center">{{ r.status }}<template v-if="r.diff"> {{ signed(r.diff) }}</template></td>
                    </tr>
                </tbody>
                <tr style="background:#d2d7eb">
                    <td><b>GRAND TOTAL</b></td>
                    <td style="text-align:right"><b>₱ {{ money(grand.recorded) }}</b></td>
                    <td style="text-align:right"><b>₱ {{ money(grand.counted) }}</b></td>
                    <td style="text-align:center"><b>{{ grand.status }}<template v-if="grand.diff"> {{ signed(grand.diff) }}</template></b></td>
                </tr>
            </table>

            <template v-if="form.remarks.trim() || remarks.length">
                <div class="rpt-sec">REMARKS</div>
                <div v-if="form.remarks.trim()" class="rpt-rem"><b>Report remarks:</b>{{ form.remarks.trim() }}</div>
                <div v-for="c in remarks" :key="c.fund_no" class="rpt-rem"><b>Collections and Deposits — Fund {{ c.fund_no }}<template v-if="c.fund_desc"> — {{ c.fund_desc }}</template>:</b>{{ [c.remark, ...c.deposit_notes.map((x) => `Deposit note: ${x}`)].filter(Boolean).join('\n') }}</div>
            </template>
            <br>
            <table style="width:100%;font-size:9pt;text-align:center">
                <tr><td>Prepared by:</td><td>Approved by:</td></tr>
                <tr style="height:34px" />
                <tr><td><b>{{ signatories.prepared.name }}</b></td><td><b>{{ signatories.approved.name }}</b></td></tr>
                <tr><td>{{ signatories.prepared.designation }}</td><td>{{ signatories.approved.designation }}</td></tr>
            </table>
        </div>

    </template>
</template>
