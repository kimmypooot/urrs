<script setup>
import { Head } from '@inertiajs/vue3';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import PrintMenu from '@/Components/Or/PrintMenu.vue';
import ReasonModal from '@/Components/Or/ReasonModal.vue';
import { ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/**
 * One official receipt, read-only (the legacy "Official Receipt" page): who and
 * what it was for, how it was paid, its lines and participants, and every print
 * request recorded for it. Edit, cancel, delete and print come with their own pages.
 */
const props = defineProps({
    or: { type: Object, required: true },
    print: { type: Object, required: true },
    actions: { type: Object, required: true },
    reported: { type: Array, default: () => [] },
    deletion: { type: Object, required: true },
});

const peso = (amount) => '₱ ' + Number(amount).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const itemColumns = [
    { key: 'code', label: 'Account Code', sortable: false },
    { key: 'nature', label: 'Nature of Collection', sortable: false },
    { key: 'descript', label: 'Description', sortable: false, value: (row) => row.descript ?? '' },
    { key: 'amount', label: 'Amount', sortable: false, align: 'right', value: (row) => peso(row.amount) },
];

const historyColumns = [
    { key: 'requested_at', label: 'Requested', sortable: false },
    { key: 'requested_by', label: 'By', sortable: false },
    { key: 'output', label: 'Output', sortable: false },
    { key: 'type', label: 'Type', sortable: false },
    { key: 'status', label: 'Recorded status', sortable: false },
];

// What the badge says about the history as a whole; "recorded" is the one that warns.
const historyBadge = {
    recorded: { tone: 'warning', text: 'Print attempt recorded' },
    none: { tone: 'neutral', text: 'No print attempt recorded' },
    unknown: { tone: 'neutral', text: 'History unknown' },
};

const cancelling = ref(false);
const deleting = ref(false);

const info = [
    ['OR Number', props.or.or_no],
    ['OR Date', props.or.or_date],
    ['Agency', props.or.agency],
    ['Fund', props.or.fund],
    ['Payor', props.or.payor],
    ['Collecting Officer', props.or.collecting_officer],
    ['Issued By', props.or.issued_by],
    ['Date Issued', props.or.issued_at],
];
</script>

<template>
    <Head :title="`OR ${or.or_no}`" />

    <PageHeader
        :title="`Official Receipt: ${or.or_no}`"
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Official Receipts', href: '/or' }, { label: `OR ${or.or_no}` }]"
    >
        <template #actions>
            <PrintMenu v-if="actions.print" :or="or" />
            <Button v-if="actions.edit" icon="pencil" :href="`/or/${or.id}/edit`">Edit</Button>
            <Button v-if="actions.cancel" variant="outline" icon="xCircle" @click="cancelling = true">Cancel OR</Button>
            <Button v-if="actions.delete" variant="danger" icon="trash" @click="deleting = true">Delete OR</Button>
            <Button variant="outline" icon="plus" href="/or/create">Issue another</Button>
            <Button variant="outline" icon="arrowLeft" href="/or">Back</Button>
        </template>
    </PageHeader>

    <div class="space-y-4">
        <Alert v-if="or.imported" tone="info" title="Imported from the legacy OR system">
            Batch {{ or.imported.batch }}, {{ or.imported.at }}. It is part of the office's history: it cannot be edited, cancelled, deleted or printed in URRS.
        </Alert>
        <Alert v-if="or.cancelled" tone="danger" title="Cancelled">
            By {{ or.cancelled.by }} on {{ or.cancelled.at }}. {{ or.cancelled.reason }}
        </Alert>
        <Alert v-else-if="or.deleted" tone="warning" title="Deleted">
            By {{ or.deleted.by }} on {{ or.deleted.at }}. {{ or.deleted.reason }}
        </Alert>

        <Alert v-if="deletion.pending" tone="warning" title="Deletion waiting for approval">A bonded officer of the office must approve or reject it under Deleted Receipts. The receipt stays until then.</Alert>

        <div class="grid gap-4 lg:grid-cols-2">
            <Card title="Receipt Information" icon="documentText">
                <dl class="grid grid-cols-[10rem_1fr] gap-y-2 text-sm">
                    <template v-for="[label, value] in info" :key="label">
                        <dt class="text-text-muted">{{ label }}</dt>
                        <dd class="text-text" :class="{ 'font-semibold': label === 'OR Number' || label === 'Payor' }">
                            {{ value }}
                            <Badge v-if="label === 'OR Date' && or.date_modified" tone="warning" class="ml-1">Manually Set</Badge>
                        </dd>
                    </template>
                </dl>
            </Card>

            <Card title="Payment Details" icon="building">
                <dl class="grid grid-cols-[10rem_1fr] gap-y-2 text-sm">
                    <dt class="text-text-muted">Payment Mode</dt>
                    <dd><Badge :tone="or.payment_tone">{{ or.payment }}</Badge></dd>
                    <template v-for="detail in or.payment_details" :key="detail.label">
                        <dt class="text-text-muted">{{ detail.label }}</dt>
                        <dd class="text-text">{{ detail.value || '—' }}</dd>
                    </template>
                    <dt class="text-text-muted">Total Amount</dt>
                    <dd class="text-lg font-semibold text-link">{{ peso(or.total) }}</dd>
                </dl>
            </Card>
        </div>

        <Card title="Nature of Collection" icon="list">
            <DataTable
                :columns="itemColumns"
                :rows="or.items"
                :searchable="false"
                :exportable="false"
                :page-size-select="false"
                :default-page-size="100"
                caption="Lines of this receipt"
                empty-text="This receipt has no lines."
            >
                <template #cell-code="{ row }"><code class="text-sm">{{ row.code }}</code></template>
                <template #cell-descript="{ row }"><span class="text-text-muted">{{ row.descript }}</span></template>
                <template #cell-amount="{ row }"><span class="font-semibold whitespace-nowrap">{{ peso(row.amount) }}</span></template>
            </DataTable>
            <p class="mt-3 text-right text-sm font-semibold text-text">Total <span class="ml-3 text-link">{{ peso(or.total) }}</span></p>

            <div v-if="or.payees.length" class="mt-4 border-t border-border pt-3">
                <p class="text-xs font-semibold text-text-muted">Payee Names ({{ or.payees.length }})</p>
                <ol class="mt-1 list-decimal pl-5 text-sm text-text">
                    <li v-for="(name, index) in or.payees" :key="index">{{ name }}</li>
                </ol>
            </div>
        </Card>

        <Card title="Print History" icon="clock">
            <template #actions>
                <Badge :tone="historyBadge[print.state].tone">{{ historyBadge[print.state].text }}</Badge>
            </template>

            <DataTable
                v-if="print.rows.length"
                :columns="historyColumns"
                :rows="print.rows"
                :searchable="false"
                :exportable="false"
                :page-size-select="false"
                :default-page-size="10"
                :numbered="false"
                caption="Print requests recorded for this receipt"
            >
                <template #cell-type="{ row }">
                    {{ row.type }}
                    <Badge v-if="row.earlier_receipt" tone="neutral" class="ml-1" title="Recorded for an earlier receipt with this OR number, which was deleted">deleted receipt</Badge>
                </template>
                <template #cell-status="{ row }">
                    {{ row.status }}
                    <span v-if="row.failure" class="text-xs text-text-muted">({{ row.failure }})</span>
                </template>
            </DataTable>
            <p v-else class="text-sm text-text-muted">
                <template v-if="print.state === 'unknown'">This receipt was issued before URRS began recording print requests, so whether it was printed is not known.</template>
                <template v-else>No print request has been recorded for this receipt.</template>
            </p>
            <p v-if="print.rows.length" class="mt-3 text-xs text-text-muted">
                Recorded statuses show how far the request went inside URRS. They do not confirm that the printer produced the receipt correctly.
            </p>
        </Card>
    </div>

    <ReasonModal :open="cancelling" id="cancel-or" tone="primary" icon="xCircle" :title="`Cancel OR ${or.or_no}`" method="post" :url="`/or/${or.id}/cancel`" confirm="Confirm cancellation" @close="cancelling = false">
        Cancellation is permanent. The OR number will be used up and <strong>cannot be reused</strong>. The record stays in the database.
        <template v-if="reported.length">
            <br /><br /><strong>Already reported:</strong> {{ reported.join('; ') }}. These may no longer match afterwards, so check them and save or submit them again if needed.
        </template>
    </ReasonModal>

    <ReasonModal :open="deleting" id="delete-or" tone="danger" icon="trash" :title="`Delete OR ${or.or_no}`" method="delete" :url="`/or/${or.id}`" :confirm="deletion.approval ? 'Send for approval' : 'Confirm delete'" @close="deleting = false">
        <template v-if="deletion.approval"><strong>This needs approval.</strong> The receipt belongs to a used-up OR number range, so a bonded officer must approve before it is deleted.<br /><br /></template>
        Unlike cancellation, deleting removes this receipt and returns OR number <strong>{{ or.or_no }}</strong> to the recycled pool, so the <strong>next receipt issued</strong> may be given this number.
        <template v-if="print.state === 'recorded'">
            <br /><br />A print request is recorded for this receipt. If the paper form with this number was printed on, use <strong>Cancel OR</strong> instead: deleting would let the next receipt be printed with this number on a different paper form.
        </template>
        <template v-if="reported.length">
            <br /><br /><strong>Already reported:</strong> {{ reported.join('; ') }}. These may no longer match afterwards, so check them and save or submit them again if needed.
        </template>
    </ReasonModal>
</template>
