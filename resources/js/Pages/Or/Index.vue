<script setup>
import { ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { alert, confirm } from '@cscro8/ui/Composables/useDialog';
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import Combobox from '@cscro8/ui/Components/Forms/Combobox.vue';
import ReceiptForm from '@/Components/Or/ReceiptForm.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import StatusBadge from '@cscro8/ui/Components/UI/StatusBadge.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/**
 * Official Receipts: every receipt on record, newest first (the legacy OR list).
 * Search, paging and per-page are the table's own query parameters; the fund
 * and date range are applied here and sent with them.
 */
const props = defineProps({
    receipts: { type: Object, required: true },
    filters: { type: Object, required: true },
    funds: { type: Array, required: true },
    canSeeDeleted: { type: Boolean, default: false },
    /** The issue form's data while the dialog is open (the /or/create page); null on the plain list. */
    issue: { type: Object, default: null },
});

// Issuing happens in a dialog over the list. A blank OR number means "the next one": the server
// takes it (a recycled number first, then the active range) when it saves, so the one shown is
// only a preview, and another person may take it first.
const open = () => router.get('/or/create', {}, { preserveScroll: true });
const close = () => router.get('/or', {}, { preserveScroll: true });

// Marks this form, so sending it again never makes a second receipt. (crypto.randomUUID needs https.)
const newUid = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');

const form = useForm({
    request_uid: '',
    office_id: '',
    or_no: '',
    or_no_manual: false,
    or_date: '',
    fund_no: '',
    payor: '',
    col_off: '',
    trans_type: 1,
    chk_bank: '', chk_no: '', chk_date: '',
    mo_no: '', mo_date: '',
    lddap_no: '', lddap_date: '',
    eft_source: '', eft_ref_no: '', eft_date: '',
    items: [{ code: '', nature: '', descript: '', amount: '', origin: 'user', qty: 1 }],
    payees: [],
});

// The pop-up shows once per cycle while numbers are low (see OrLowAlert); the banner always shows.
const popup = ref(false);

// Start a fresh form each time the dialog opens, not when the page re-renders with errors.
watch(() => props.issue !== null, (isOpen) => {
    if (!isOpen) return;
    form.defaults({ ...form.data(), request_uid: newUid(), or_no: '', or_no_manual: false, office_id: props.issue.officeId ?? '', or_date: props.issue.today, fund_no: props.issue.defaultFund ?? '', col_off: props.issue.colOff, items: [{ code: '', nature: '', descript: '', amount: '', origin: 'user', qty: 1 }], payees: [] }).reset();
    form.clearErrors();
    popup.value = props.issue.lowAlert.due;
}, { immediate: true });

const understood = () => {
    popup.value = false;
    router.post('/or/low-alert', { range_id: props.issue.lowAlert.range_id, mark: props.issue.lowAlert.mark, remaining: props.issue.inventory.remaining }, { preserveScroll: true, preserveState: true });
};

// An administrator picking another office reloads that office's number, funds and signatories under the form.
const switchOffice = (id) => {
    form.office_id = id;
    router.get('/or/create', { office_id: id }, { only: ['issue'], preserveState: true, preserveScroll: true, replace: true });
};

// The receipt may or may not have been saved. The form stays as it is.
const noReply = () => {
    alert({
        title: 'No confirmation from URRS',
        text: props.issue?.safeToResend
            ? 'The receipt may already have been issued. Keep this form open and click Issue receipt again: if it was issued, URRS opens that receipt and does not make a second one. If you close the form, check the receipts list before issuing it again.'
            : 'The receipt may already have been issued. Check the receipts list in another tab before you issue it again.',
        icon: 'warning',
    });

    return false;
};

const submit = async () => {
    const choice = props.issue.officeChoices?.find((o) => o.value === Number(form.office_id));
    if (choice && !choice.test && choice.value !== props.issue.ownOfficeId
        && !(await confirm({ title: 'Issue for another office?', text: `This uses ${form.or_no_manual ? `OR number ${form.or_no}` : 'the next OR number'} of ${choice.label} and is recorded in the Audit Log as issued by you for that office.`, confirmText: 'Issue receipt', tone: 'danger' }))) return;
    form.post('/or', {
        preserveScroll: true,
        preserveState: true,
        onNetworkError: noReply,
        onHttpException: (response) => (response.status >= 500 ? noReply() : undefined),
    });
};

// Regional Viewers and Administrators see every office: a column says whose receipt it is, and a filter narrows it.
const officeView = usePage().props.officeView;
const officeId = ref(String(props.filters.office_id ?? officeView?.current ?? '') === '0' ? '' : String(props.filters.office_id ?? officeView?.current ?? ''));
const officeOptions = [{ value: '', label: 'All offices' }, ...(officeView?.offices ?? [])];

const fundNo = ref(props.filters.fund_no ?? '');
const dateFrom = ref(props.filters.date_from ?? '');
const dateTo = ref(props.filters.date_to ?? '');

const visit = (query) =>
    router.get('/or', query, { only: ['receipts', 'filters'], preserveState: true, replace: true });

const apply = () =>
    visit({
        search: props.filters.search || undefined,
        per_page: props.filters.per_page || undefined,
        fund_no: fundNo.value || undefined,
        office_id: officeView ? officeId.value || 0 : undefined,
        date_from: dateFrom.value || undefined,
        date_to: dateTo.value || undefined,
    });

const clear = () => {
    fundNo.value = dateFrom.value = dateTo.value = officeId.value = '';
    visit(officeView ? { office_id: 0 } : {});
};

const columns = [
    ...(officeView ? [{ key: 'office', label: 'Office', sortable: false, value: (row) => row.office ?? '—' }] : []),
    { key: 'or_no', label: 'OR No.', sortable: false },
    { key: 'or_date', label: 'Date', sortable: false, value: (row) => mdy(row.or_date) },
    { key: 'payor', label: 'Payor', sortable: false },
    { key: 'fund_no', label: 'Fund', sortable: false },
    { key: 'descriptions', label: 'Description', sortable: false, value: (row) => row.descriptions.join(' / ') },
    { key: 'payment', label: 'Payment', sortable: false },
    { key: 'total', label: 'Total', sortable: false, align: 'right', value: (row) => peso(row.total) },
    { key: 'status', label: 'Status', sortable: false, align: 'center', value: (row) => (row.cancelled ? 'Cancelled' : 'Active') },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '3.5rem' },
];

// The date arrives as YYYY-MM-DD; reformat the text so no timezone can shift it.
const mdy = (iso) => iso.slice(5, 7) + '/' + iso.slice(8, 10) + '/' + iso.slice(0, 4);
const peso = (amount) => '₱ ' + Number(amount).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
</script>

<template>
    <Head title="Official Receipts" />

    <PageHeader title="Official Receipts" description="Every receipt on record, newest first." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Official Receipts' }]" >
        <template #actions>
            <Button v-if="canSeeDeleted" variant="outline" icon="archive" href="/or/deleted">Deleted receipts</Button>
            <Button icon="plus" @click="open">Issue OR</Button>
        </template>
    </PageHeader>

    <Modal :open="issue !== null" title="Issue Official Receipt" size="xl" icon="documentText" :dismissible="!form.processing" @close="close">
        <template v-if="issue">
            <div v-if="issue.officeChoices" class="mb-4 max-w-md">
                <label for="issue-office" class="mb-1 block text-xs font-medium text-text-muted">Issuing for (administrator)</label>
                <Combobox id="issue-office" :model-value="form.office_id" :options="issue.officeChoices" placeholder="Choose an office" @update:model-value="switchOffice" />
            </div>
            <p v-else class="mb-4 flex items-center gap-2 text-sm text-text-muted">
                <Icon name="building" class="h-4 w-4" />
                Issuing for <strong class="text-text">{{ issue.issuingFor ?? 'no office' }}</strong>
                <span v-if="!issue.issuingFor">(not placed in an office in IMIS)</span>
            </p>
            <Alert v-if="issue.blocked" tone="danger" title="New receipts cannot be issued" class="mb-4">{{ issue.blocked }}</Alert>
            <Alert v-else-if="!issue.next" tone="warning" title="No OR number is available" class="mb-4">
                There is no active OR number range, or it is used up.
                <template v-if="issue.canManageRanges"> <a href="/maintenance/or-ranges" class="font-medium underline">Set one under OR Number Ranges.</a></template>
                <template v-else> Ask an administrator to set one.</template>
            </Alert>
            <Alert v-else-if="issue.inventory.status === 'low'" tone="warning" :title="issue.inventory.message.title" class="mb-4">{{ issue.inventory.message.summary }}. {{ issue.inventory.message.guidance }}</Alert>
            <Alert v-if="issue.office && !issue.blocked && issue.next" tone="info" class="mb-4">Funds shown are those active for {{ issue.office }}.</Alert>

            <ReceiptForm :form="form" :funds="issue.funds" :modes="issue.modes" :signatories="issue.signatories" :banks="issue.banks" :payee-names="issue.payeeNames" :today="issue.today" :auto-number="issue.next?.or_no ?? null" issuing @submit="submit" />
        </template>
        <template #footer>
            <Button variant="outline" :disabled="form.processing" @click="close">Cancel</Button>
            <Button type="submit" form="receipt-form" icon="check" :disabled="form.processing || !issue?.next || issue?.blocked !== null">Issue receipt</Button>
        </template>
    </Modal>

    <Modal :open="popup && issue?.inventory.message !== null" :title="issue?.inventory.message?.title ?? ''" tone="warning" @close="understood">
        <p class="font-medium">{{ issue?.inventory.message?.lead }}</p>
        <p class="mt-2">{{ issue?.inventory.message?.summary }}. Alert threshold: {{ issue?.inventory.threshold }}.</p>
        <p class="mt-2 text-text-muted">{{ issue?.inventory.message?.guidance }}</p>
        <p v-if="issue?.inventory.message?.next" class="mt-2 text-text-muted">{{ issue.inventory.message.next }}</p>
        <p class="mt-3 text-xs text-text-muted">{{ issue?.lowAlert.describe }}</p>
        <template #footer><Button @click="understood">OK, I understand</Button></template>
    </Modal>

    <Card>
        <form class="mb-4 grid gap-3 rounded-md bg-surface-muted p-3 sm:grid-cols-2" :class="officeView ? 'lg:grid-cols-9' : 'lg:grid-cols-6'" @submit.prevent="apply">
            <div v-if="officeView" class="lg:col-span-3">
                <label for="filter-office" class="mb-1 block text-xs font-medium text-text-muted">Office</label>
                <Combobox id="filter-office" v-model="officeId" :options="officeOptions" />
            </div>
            <div class="lg:col-span-2">
                <label for="filter-fund" class="mb-1 block text-xs font-medium text-text-muted">Fund</label>
                <Combobox id="filter-fund" v-model="fundNo" :options="[{ value: '', label: 'All funds' }, ...funds]" />
            </div>
            <div>
                <label for="filter-from" class="mb-1 block text-xs font-medium text-text-muted">Issued from</label>
                <DatePicker id="filter-from" v-model="dateFrom" type="date" clearable />
            </div>
            <div>
                <label for="filter-to" class="mb-1 block text-xs font-medium text-text-muted">Issued to</label>
                <DatePicker id="filter-to" v-model="dateTo" type="date" clearable />
            </div>
            <div class="flex items-end gap-2 lg:col-span-2">
                <Button type="submit" icon="funnel">Filter</Button>
                <button type="button" class="rounded-md px-3 py-2 text-sm text-link hover:underline" @click="clear">Clear</button>
            </div>
        </form>

        <DataTable
            :columns="columns"
            :paginator="receipts"
            :query="filters"
            url="/or"
            :only="['receipts', 'filters']"
            :page-sizes="[15, 25, 50, 100]"
            :default-page-size="15"
            :numbered="false"
            :row-class="(row) => (row.cancelled ? 'bg-danger-bg' : null)"
            caption="Official receipts"
            export-name="official-receipts"
            empty-text="No receipts match these filters. Widen the date range, choose All funds, or clear the search."
        >
            <template #cell-or_no="{ row }">
                <span class="font-semibold">{{ row.or_no }}</span>
            </template>
            <template #cell-or_date="{ row }">
                {{ mdy(row.or_date) }}
                <Icon v-if="row.date_modified" name="pencil" size="xs" class="ml-1 inline text-warning-fg" title="Date manually set" />
            </template>
            <template #cell-fund_no="{ row }">
                <Badge tone="info" :title="row.fund_desc">{{ row.fund_no }}</Badge>
            </template>
            <template #cell-descriptions="{ row }">
                <span v-if="row.descriptions.length" class="line-clamp-2 text-sm" :title="row.descriptions.join(' / ')">
                    <template v-for="(text, index) in row.descriptions" :key="index">{{ text }}<br v-if="index < row.descriptions.length - 1" /></template>
                </span>
                <span v-else class="text-text-muted">—</span>
            </template>
            <template #cell-payment="{ row }">
                <Badge :tone="row.payment_tone">{{ row.payment }}</Badge>
            </template>
            <template #cell-total="{ row }">
                <span class="font-semibold whitespace-nowrap">{{ peso(row.total) }}</span>
            </template>
            <template #cell-status="{ row }">
                <StatusBadge :status="row.cancelled ? 'critical' : 'active'" :label="row.cancelled ? 'Cancelled' : 'Active'" />
            </template>
            <template #cell-actions="{ row }">
                <ActionButton icon="eye" tone="neutral" :label="`View OR ${row.or_no}`" :href="`/or/${row.id}`" />
            </template>
        </DataTable>
    </Card>
</template>
