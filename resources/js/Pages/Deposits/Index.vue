<script setup>
import SignedBy from '@/Components/Reports/SignedBy.vue';
import { signedBy } from '@/Utils/signedBy';
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import Combobox from '@cscro8/ui/Components/Forms/Combobox.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import FormModal from '@/Components/Admin/FormModal.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import SaveOfficeNotice from '@/Components/SaveOfficeNotice.vue';
import { useSaveOffice } from '@/Composables/useSaveOffice';

defineOptions({ layout: AppLayout });

// A remark is saved for one office, so with all offices shown it is read and not changed.
const { mustChoose, withOffice } = useSaveOffice();

/** Collections & Deposits: what each fund collected per day against what was deposited, and the day's remark. */
const props = defineProps({
    filters: { type: Object, required: true },
    byFund: { type: Array, required: true },
    totals: { type: Object, required: true },
    byOffice: { type: Boolean, default: false },
    remarkOnly: { type: Array, required: true },
    funds: { type: Array, required: true },
    modes: { type: Array, required: true },
    meta: { type: Object, required: true },
    remarkMax: { type: Number, required: true },
});

const money = (v) => '₱' + Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const signed = (v) => (Math.abs(v) < 0.005 ? money(0) : (v > 0 ? '+' : '−') + money(Math.abs(v)));
const day = (d) => new Date(d + 'T00:00:00').toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' });
const weekday = (d) => new Date(d + 'T00:00:00').toLocaleDateString('en-US', { weekday: 'long' });
const short = (d) => new Date(d + 'T00:00:00').toLocaleDateString('en-US', { month: '2-digit', day: '2-digit', year: 'numeric' });
const tone = { balanced: 'success', under: 'warning', over: 'danger' };
const label = (row) => (row.status === 'balanced' ? 'Balanced' : row.status === 'over' ? 'Over-Deposit' : row.has_deposits ? 'Under-Deposit' : 'No Deposit Yet');
const rowClass = { balanced: 'bg-success-subtle/40', under: 'bg-warning-subtle/40', over: 'bg-danger-subtle/40' };
const varClass = (v) => (v > 0.004 ? 'text-danger-fg' : v < -0.004 ? 'text-warning-fg' : 'text-success-fg');

const filter = useForm({ from: props.filters.from, to: props.filters.to, fund_no: props.filters.fund_no });
const apply = () => router.get('/deposits', { from: filter.from, to: filter.to, fund_no: filter.fund_no || undefined }, { preserveState: true });
const query = computed(() => new URLSearchParams(Object.entries({ from: props.filters.from, to: props.filters.to, fund_no: props.filters.fund_no }).filter(([, v]) => v)).toString() + signedBy());
const fundOptions = computed(() => [{ value: '', label: 'All Funds' }, ...props.funds.map((f) => ({ value: f.fund_no, label: `${f.fund_no} — ${f.fund_desc}` }))]);
const modeOptions = computed(() => props.modes.map((m) => ({ value: m.code, label: m.label })));

// Deposit window: null, or { id|null } while adding (collection_date + fund_no) / editing one deposit.
const dep = ref(null);
const depForm = useForm({ collection_date: '', fund_no: '', deposit_date: '', mode_code: '', amount: '', remarks: '', meta: {} });
const modeFields = computed(() => props.meta[depForm.mode_code] ?? []);
const openDeposit = (fund, row, d = null) => {
    depForm.clearErrors();
    depForm.defaults({ collection_date: row.collection_date, fund_no: fund.fund_no, deposit_date: d?.deposit_date ?? row.collection_date, mode_code: d?.mode_code ?? props.modes[0]?.code ?? '', amount: d ? String(d.amount) : '', remarks: d?.remarks ?? '', meta: { ...(d?.meta ?? {}) } }).reset();
    dep.value = { id: d?.id ?? null, fund: `${fund.fund_no} — ${fund.fund_desc}`, date: row.collection_date, collected: row.total_collections, deposited: row.total_deposits };
};
const saveDeposit = () => {
    const opts = { preserveScroll: true, onSuccess: () => (dep.value = null) };
    // Only the details the chosen mode needs are sent.
    depForm.transform((d) => withOffice({ ...d, meta: Object.fromEntries(modeFields.value.map((f) => [f.key, d.meta[f.key] ?? ''])) }));
    dep.value.id ? depForm.put(`/deposits/${dep.value.id}`, opts) : depForm.post('/deposits', opts);
};
const removeDeposit = async (d) => {
    if (await confirm({ title: 'Delete this deposit?', text: `${money(d.amount)} deposited on ${short(d.deposit_date)} will be removed and the day's variance recomputed.`, tone: 'danger', confirmText: 'Delete' })) {
        router.delete(`/deposits/${d.id}`, { preserveScroll: true });
    }
};

// Remark window: any date and fund, with or without a deposit.
const rem = ref(null);
const remForm = useForm({ collection_date: '', fund_no: '', remarks: '', clear: false });
const openRemark = (fundNo, date, text = '') => {
    remForm.clearErrors();
    remForm.defaults({ collection_date: date, fund_no: fundNo, remarks: text, clear: false }).reset();
    rem.value = { had: text !== '' };
};
const saveRemark = (clear = false) => {
    remForm.clear = clear;
    remForm.transform(withOffice).post('/deposits/remarks', { preserveScroll: true, onSuccess: () => (rem.value = null) });
};
</script>

<template>
    <Head title="Collections & Deposits" />

    <PageHeader title="Collections & Deposits" description="What each fund collected per day against what was deposited." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Reports' }, { label: 'Collections & Deposits' }]">
        <template #actions>
            <Button v-if="!mustChoose" variant="outline" icon="chat" @click="openRemark(filters.fund_no || funds[0]?.fund_no || '', filters.to)">Remarks</Button>
            <Button variant="danger" icon="printer" :href="`/deposits/pdf?${query}`" external>PDF</Button>
            <Button variant="success" icon="download" :href="`/deposits/csv?${query}`" external>CSV</Button>
        </template>
    </PageHeader>

    <SignedBy />
    <SaveOfficeNotice />

    <Card class="mb-4">
        <form class="grid items-end gap-3 md:grid-cols-[1fr_1fr_2fr_auto]" @submit.prevent="apply">
            <div><label for="from" class="block text-sm font-medium text-text">From</label><DatePicker id="from" v-model="filter.from" class="mt-1" /></div>
            <div><label for="to" class="block text-sm font-medium text-text">To</label><DatePicker id="to" v-model="filter.to" class="mt-1" /></div>
            <div><label for="fund" class="block text-sm font-medium text-text">Fund</label><Combobox id="fund" v-model="filter.fund_no" class="mt-1" :options="fundOptions" /></div>
            <div class="flex gap-2">
                <Button type="submit" icon="search">View</Button>
                <Button variant="outline" href="/deposits">Reset</Button>
            </div>
        </form>
    </Card>

    <div class="mb-4 flex flex-wrap gap-2 text-xs">
        <Badge tone="success">Balanced</Badge><Badge tone="warning">Under Deposit</Badge><Badge tone="danger">Over Deposit</Badge><Badge tone="neutral">No Deposit Yet</Badge>
    </div>

    <EmptyState v-if="!byFund.length" title="No collections found" description="Nothing was collected or deposited in the selected period." />

    <Card v-for="fund in byFund" :key="fund.fund_no" class="mb-6" :title="`${fund.fund_no} — ${fund.fund_desc}`">
        <template #actions>
            <span class="text-sm text-text-muted">
                Collections <strong>{{ money(fund.subtotals.total_collections) }}</strong> · Deposited <strong>{{ money(fund.subtotals.total_deposits) }}</strong> · Overall variance
                <strong :class="varClass(fund.subtotals.overall_variance)">{{ signed(fund.subtotals.overall_variance) }}</strong>
            </span>
        </template>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead class="bg-surface-muted text-xs">
                    <tr>
                        <th rowspan="2" class="border border-border p-2">Collection Date</th>
                        <th v-if="byOffice" rowspan="2" class="border border-border p-2">Office</th>
                        <th rowspan="2" class="border border-border p-2">OR Numbers</th>
                        <th rowspan="2" class="border border-border p-2 text-right">Total Collections</th>
                        <th colspan="3" class="border border-border p-2">Deposit Details</th>
                        <th rowspan="2" class="border border-border p-2 text-right">Daily Deposit Variance</th>
                        <th rowspan="2" class="border border-border p-2">Status</th>
                        <th rowspan="2" class="border border-border p-2">Actions</th>
                    </tr>
                    <tr>
                        <th class="border border-border p-2">Deposit Date</th>
                        <th class="border border-border p-2">Mode</th>
                        <th class="border border-border p-2 text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="row in fund.rows" :key="row.collection_date + row.office">
                        <tr v-for="(d, i) in row.deposits.length ? row.deposits : [null]" :key="d?.id ?? 'none'" :class="rowClass[row.status]">
                            <template v-if="i === 0">
                                <td :rowspan="Math.max(1, row.deposits.length)" class="border border-border p-2 text-center align-middle font-semibold">
                                    {{ day(row.collection_date) }}<br /><span class="text-xs font-normal text-text-muted">{{ weekday(row.collection_date) }}</span>
                                </td>
                                <td v-if="byOffice" :rowspan="Math.max(1, row.deposits.length)" class="border border-border p-2 text-center align-middle text-xs font-semibold">{{ row.office }}</td>
                                <td :rowspan="Math.max(1, row.deposits.length)" class="max-w-[10rem] break-words border border-border p-2 align-middle text-xs">{{ row.or_range_display }}</td>
                                <td :rowspan="Math.max(1, row.deposits.length)" class="border border-border p-2 text-right align-middle font-semibold">{{ money(row.total_collections) }}</td>
                            </template>
                            <td v-if="!d" colspan="3" class="border border-border p-2 text-center text-xs text-text-muted">— no deposit recorded —</td>
                            <template v-else>
                                <td class="border border-border p-2 text-center text-xs">{{ short(d.deposit_date) }}</td>
                                <td class="border border-border p-2 text-xs">
                                    <Badge tone="info">{{ d.mode_label }}</Badge>
                                    <span v-if="Object.keys(d.meta).length" class="block text-text-muted">{{ Object.values(d.meta).join(' | ') }}</span>
                                    <span class="mt-1 flex gap-1">
                                        <ActionButton icon="pencil" tone="primary" :label="`Edit deposit ${short(d.deposit_date)}`" @click="openDeposit(fund, row, d)" />
                                        <ActionButton icon="trash" tone="danger" :label="`Delete deposit ${short(d.deposit_date)}`" @click="removeDeposit(d)" />
                                    </span>
                                </td>
                                <td class="border border-border p-2 text-right text-xs">{{ money(d.amount) }}</td>
                            </template>
                            <template v-if="i === 0">
                                <td :rowspan="Math.max(1, row.deposits.length)" class="border border-border p-2 text-right align-middle font-semibold" :class="varClass(row.daily_variance)">{{ signed(row.daily_variance) }}</td>
                                <td :rowspan="Math.max(1, row.deposits.length)" class="border border-border p-2 align-middle">
                                    <Badge :tone="tone[row.status] ?? 'neutral'">{{ label(row) }}</Badge>
                                    <p v-if="row.remark" class="mt-1 max-w-[15rem] whitespace-pre-wrap break-words text-xs text-text-muted">{{ row.remark }}</p>
                                </td>
                                <td :rowspan="Math.max(1, row.deposits.length)" class="border border-border p-2 text-center align-middle">
                                    <div class="flex justify-center gap-1">
                                        <ActionButton icon="plus" tone="primary" label="Add deposit" @click="openDeposit(fund, row)" />
                                        <ActionButton v-if="!mustChoose" icon="chat" :tone="row.remark ? 'warning' : 'neutral'" :label="row.remark ? 'Edit remarks' : 'Add remarks'" @click="openRemark(fund.fund_no, row.collection_date, row.remark)" />
                                    </div>
                                </td>
                            </template>
                        </tr>
                    </template>
                </tbody>
                <tfoot class="bg-surface-muted font-semibold">
                    <tr>
                        <td :colspan="byOffice ? 3 : 2" class="border border-border p-2 text-right">Subtotal — {{ fund.fund_desc }}</td>
                        <td class="border border-border p-2 text-right">{{ money(fund.subtotals.total_collections) }}</td>
                        <td colspan="2" class="border border-border p-2 text-right">Total Deposited:</td>
                        <td class="border border-border p-2 text-right">{{ money(fund.subtotals.total_deposits) }}</td>
                        <td class="border border-border p-2 text-right" :class="varClass(fund.subtotals.overall_variance)">{{ signed(fund.subtotals.overall_variance) }}</td>
                        <td colspan="2" class="border border-border p-2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="mt-3 text-sm">
            <div class="mb-1 font-semibold uppercase text-text-muted">Remarks</div>
            <ol v-if="fund.remarks.has_variance" class="mb-1 list-decimal space-y-1 pl-5">
                <li v-for="line in fund.remarks.lines" :key="line">{{ line }}</li>
            </ol>
            <p class="text-text-muted">{{ fund.remarks.note }}</p>
        </div>
    </Card>

    <Card v-if="byFund.length" class="mb-6">
        <div class="grid gap-4 text-center md:grid-cols-3">
            <div><div class="text-xs font-semibold uppercase text-text-muted">Total Collections</div><div class="text-xl font-bold">{{ money(totals.total_collections) }}</div></div>
            <div><div class="text-xs font-semibold uppercase text-text-muted">Total Deposited</div><div class="text-xl font-bold text-success-fg">{{ money(totals.total_deposits) }}</div></div>
            <div>
                <div class="text-xs font-semibold uppercase text-text-muted">Overall Deposit Variance</div>
                <div class="text-xl font-bold" :class="varClass(totals.overall_variance)">{{ signed(totals.overall_variance) }}</div>
                <div class="text-xs text-text-muted">Total deposits − total collections. Positive = over-deposit, negative = under-deposit.</div>
            </div>
        </div>
    </Card>

    <Card v-if="remarkOnly.length" title="Remarks on dates without collections or deposits">
        <ul class="divide-y divide-border text-sm">
            <li v-for="r in remarkOnly" :key="r.fund_no + r.collection_date + r.office" class="flex items-start justify-between gap-3 py-2">
                <div>
                    <div class="font-medium">{{ day(r.collection_date) }} · {{ r.fund_no }} — {{ r.fund_desc }}<template v-if="r.office"> · {{ r.office }}</template></div>
                    <div class="whitespace-pre-wrap break-words text-text-muted">{{ r.remarks }}</div>
                </div>
                <ActionButton v-if="!mustChoose" icon="chat" tone="warning" label="Edit remarks" @click="openRemark(r.fund_no, r.collection_date, r.remarks)" />
            </li>
        </ul>
    </Card>

    <FormModal :open="dep !== null" :title="dep?.id ? 'Edit deposit' : 'Add deposit'" id="deposit" :processing="depForm.processing" @close="dep = null" @submit="saveDeposit">
        <Alert tone="info">
            <strong>{{ dep?.fund }}</strong> · collected {{ dep && day(dep.date) }}: {{ dep && money(dep.collected) }}, deposited so far {{ dep && money(dep.deposited) }}.
        </Alert>
        <div>
            <label for="deposit_date" class="block text-sm font-medium text-text">Deposit Date</label>
            <DatePicker id="deposit_date" v-model="depForm.deposit_date" class="mt-1" required :invalid="Boolean(depForm.errors.deposit_date)" />
            <p v-if="depForm.errors.deposit_date" class="mt-1 text-sm text-danger-fg">{{ depForm.errors.deposit_date }}</p>
        </div>
        <div>
            <label for="mode_code" class="block text-sm font-medium text-text">Mode of Deposit</label>
            <Select id="mode_code" v-model="depForm.mode_code" class="mt-1" :options="modeOptions" />
            <p v-if="depForm.errors.mode_code" class="mt-1 text-sm text-danger-fg">{{ depForm.errors.mode_code }}</p>
        </div>
        <TextInput id="amount" v-model="depForm.amount" label="Amount" type="number" min="0.01" step="0.01" required :error="depForm.errors.amount" />
        <TextInput v-for="f in modeFields" :id="`meta_${f.key}`" :key="f.key" v-model="depForm.meta[f.key]" :label="f.label" required maxlength="255" :error="depForm.errors[`meta.${f.key}`]" />
        <TextInput id="dep_remarks" v-model="depForm.remarks" label="Remarks" maxlength="255" helper-text="Optional" :error="depForm.errors.remarks" />
    </FormModal>

    <FormModal :open="rem !== null" title="Remarks" id="remark" :processing="remForm.processing" @close="rem = null" @submit="saveRemark(false)">
        <div>
            <label for="rem_date" class="block text-sm font-medium text-text">Collection Date</label>
            <DatePicker id="rem_date" v-model="remForm.collection_date" class="mt-1" required :invalid="Boolean(remForm.errors.collection_date)" />
            <p v-if="remForm.errors.collection_date" class="mt-1 text-sm text-danger-fg">{{ remForm.errors.collection_date }}</p>
        </div>
        <div>
            <label for="rem_fund" class="block text-sm font-medium text-text">Fund</label>
            <Combobox id="rem_fund" v-model="remForm.fund_no" class="mt-1" :options="fundOptions.slice(1)" />
            <p v-if="remForm.errors.fund_no" class="mt-1 text-sm text-danger-fg">{{ remForm.errors.fund_no }}</p>
        </div>
        <div>
            <label for="rem_text" class="block text-sm font-medium text-text">Remarks</label>
            <Textarea id="rem_text" v-model="remForm.remarks" class="mt-1" :rows="5" :maxlength="remarkMax" :invalid="Boolean(remForm.errors.remarks)" />
            <p class="mt-1 text-xs text-text-muted">Saved with the day, with or without a deposit. Up to {{ remarkMax }} characters.</p>
            <p v-if="remForm.errors.remarks" class="mt-1 text-sm text-danger-fg">{{ remForm.errors.remarks }}</p>
        </div>
        <Button v-if="rem?.had" type="button" variant="link" @click="saveRemark(true)">Clear remarks</Button>
    </FormModal>
</template>
