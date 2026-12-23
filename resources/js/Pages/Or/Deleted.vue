<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import ReasonModal from '@/Components/Or/ReasonModal.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/**
 * Deleted receipts, kept for audit with the reason and remarks, and the deletions
 * waiting for a bonded officer. `refusal` says why this person cannot decide.
 */
const props = defineProps({
    requests: { type: Array, required: true },
    deleted: { type: Object, required: true },
    filters: { type: Object, required: true },
});

const peso = (amount) => '₱ ' + Number(amount ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const when = (s) => (s ? new Date(s.replace(' ', 'T')).toLocaleString('en-US', { month: '2-digit', day: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—');

const requestColumns = [
    { key: 'or_no', label: 'OR Number', sortable: false },
    { key: 'payor', label: 'Payor', sortable: false, value: (r) => r.receipt.payor },
    { key: 'total', label: 'Total', sortable: false, align: 'right', value: (r) => peso(r.receipt.total) },
    { key: 'reason', label: 'Reason', sortable: false },
    { key: 'requested_by', label: 'Requested By', sortable: false },
    { key: 'requested_at', label: 'Requested', sortable: false, value: (r) => when(r.requested_at) },
    { key: 'status', label: 'Status', sortable: false },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '9rem' },
];
const deletedColumns = [
    { key: 'or_no', label: 'OR Number', sortable: false },
    { key: 'office', label: 'Office', sortable: false, value: (r) => r.office ?? '—' },
    { key: 'payor', label: 'Payor', sortable: false, value: (r) => r.receipt.payor ?? '—' },
    { key: 'total', label: 'Total', sortable: false, align: 'right', value: (r) => peso(r.receipt.total) },
    { key: 'reason', label: 'Reason', sortable: false, value: (r) => r.reason ?? '—' },
    { key: 'requested_by', label: 'Deleted / Requested By', sortable: false },
    { key: 'approved_by', label: 'Approved By', sortable: false, value: (r) => (r.approved_by ? r.approved_by + (r.self_approved ? ' (self-approved)' : '') : '—') },
    { key: 'remarks', label: 'Remarks', sortable: false, value: (r) => r.remarks ?? '—' },
    { key: 'deleted_at', label: 'Deleted', sortable: false, value: (r) => when(r.deleted_at) },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '3.5rem' },
];

const deciding = ref(null); // { row, act }
const viewing = ref(null);
const query = computed(() => props.filters);

const facts = computed(() => {
    const v = viewing.value;
    if (!v) return [];
    const r = v.receipt;
    return [
        ['OR date', r.or_date],
        ['Fund', r.fund_no],
        ['Payor', r.payor],
        ['Collecting officer', r.col_off],
        ['Mode of payment', r.payment],
        ['Total', peso(r.total)],
        ['Participants', (r.payees ?? []).join('; ')],
        ['Reason for deletion', v.reason],
        ['Requested by', v.requested_by],
        ['Decided by', (v.approved_by ?? v.decided_by ?? '') + (v.self_approved ? ' (self-approved)' : '')],
        ['Remarks', v.remarks],
    ].filter(([, value]) => value);
});
</script>

<template>
    <Head title="Deleted Receipts" />

    <PageHeader
        title="Deleted Receipts"
        description="Receipts removed from the records, kept here for audit, and deletions waiting for approval."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Official Receipts', href: '/or' }, { label: 'Deleted Receipts' }]"
    />

    <div class="space-y-4">
        <Card v-if="requests.length" title="Deletion requests" icon="clock">
            <p class="mb-3 text-sm text-text-muted">A receipt of a used-up OR number range is deleted only when a bonded officer of its office approves. An officer who approves their own request is recorded as self-approved.</p>
            <DataTable :columns="requestColumns" :rows="requests" :numbered="false" :searchable="false" :exportable="false" :page-size-select="false" :default-page-size="50" caption="Deletion requests">
                <template #cell-or_no="{ row }"><span class="font-semibold">{{ row.or_no }}</span><span v-if="row.office" class="block text-xs text-text-muted">{{ row.office }}</span></template>
                <template #cell-status="{ row }">
                    <Badge :tone="row.status === 'pending' ? 'warning' : 'neutral'">{{ row.status === 'pending' ? 'Waiting for approval' : 'Rejected' }}</Badge>
                    <span v-if="row.refusal" class="mt-1 block text-xs text-text-muted">{{ row.refusal }}</span>
                    <span v-else-if="row.remarks" class="mt-1 block text-xs text-text-muted">{{ row.decided_by }}: {{ row.remarks }}</span>
                </template>
                <template #cell-actions="{ row }">
                    <div class="flex justify-center gap-1">
                        <ActionButton icon="eye" tone="primary" :label="`View OR ${row.or_no}`" @click="viewing = row" />
                        <template v-if="row.status === 'pending' && !row.refusal">
                            <ActionButton icon="check" tone="success" :label="`Approve deleting OR ${row.or_no}`" @click="deciding = { row, act: 'approve' }" />
                            <ActionButton icon="xCircle" tone="danger" :label="`Reject deleting OR ${row.or_no}`" @click="deciding = { row, act: 'reject' }" />
                        </template>
                    </div>
                </template>
            </DataTable>
        </Card>

        <Card title="Deleted receipts" icon="archive">
            <DataTable :columns="deletedColumns" :paginator="deleted" :query="query" url="/or/deleted" :only="['deleted', 'filters']" :page-sizes="[25, 50, 100]" :default-page-size="25" :numbered="false" caption="Deleted receipts" export-name="deleted-receipts" empty-text="No deleted receipts found.">
                <template #cell-or_no="{ row }"><span class="font-semibold">{{ row.or_no }}</span></template>
                <template #cell-approved_by="{ row }">{{ row.approved_by ?? '—' }}<Badge v-if="row.self_approved" tone="warning" class="ml-1">Self-approved</Badge></template>
                <template #cell-actions="{ row }"><ActionButton icon="eye" tone="primary" :label="`View deleted OR ${row.or_no}`" @click="viewing = row" /></template>
            </DataTable>
        </Card>
    </div>

    <Modal :open="viewing !== null" :title="`OR ${viewing?.or_no ?? ''}`" size="lg" @close="viewing = null">
        <template v-if="viewing">
            <dl class="grid grid-cols-[10rem_1fr] gap-y-2 text-sm">
                <template v-for="[label, value] in facts" :key="label">
                    <dt class="text-text-muted">{{ label }}</dt>
                    <dd class="text-text wrap-anywhere">{{ value }}</dd>
                </template>
            </dl>
            <ul v-if="viewing.receipt.items?.length" class="mt-4 divide-y divide-border border-t border-border text-sm">
                <li v-for="(item, index) in viewing.receipt.items" :key="index" class="flex justify-between gap-4 py-2">
                    <span>{{ item.nature }}<span v-if="item.descript" class="block text-xs text-text-muted">{{ item.descript }}</span></span>
                    <span class="whitespace-nowrap font-semibold">{{ peso(item.amount) }}</span>
                </li>
            </ul>
            <p v-else class="mt-4 text-sm text-text-muted">Its lines were not recorded: it was deleted before URRS kept the whole receipt.</p>
        </template>
        <template #footer><Button variant="outline" @click="viewing = null">Close</Button></template>
    </Modal>

    <ReasonModal
        :open="deciding !== null"
        id="decide-deletion"
        :tone="deciding?.act === 'approve' ? 'danger' : 'primary'"
        :icon="deciding?.act === 'approve' ? 'trash' : 'xCircle'"
        :title="`${deciding?.act === 'approve' ? 'Approve' : 'Reject'} deleting OR ${deciding?.row.or_no ?? ''}`"
        label="Remarks"
        method="post"
        :url="`/or/deleted/${deciding?.row.id}/${deciding?.act}`"
        :confirm="deciding?.act === 'approve' ? 'Approve and delete' : 'Reject'"
        @close="deciding = null"
    >
        <template v-if="deciding?.act === 'approve'">
            The receipt of <strong>{{ deciding.row.receipt.payor }}</strong> for {{ peso(deciding.row.receipt.total) }} is removed from the records and reports, and its number can be issued again. Reason given by {{ deciding.row.requested_by }}: {{ deciding.row.reason }}
            <template v-if="deciding.row.own"><br /><br /><strong>You asked for this deletion.</strong> It will be recorded as self-approved in the Audit Log.</template>
        </template>
        <template v-else>The receipt stays as it is.</template>
    </ReasonModal>
</template>
