<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** What a database restore undid, for the office to put right from its paper copies. */
defineProps({ receipts: { type: Array, required: true } });

const KINDS = {
    missing: { label: 'Enter again', tone: 'danger' },
    changed: { label: 'Change again', tone: 'warning' },
    deleted: { label: 'Delete again', tone: 'warning' },
};
const peso = (amount) => '₱ ' + Number(amount ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const columns = [
    { key: 'kind', label: 'To do', value: (r) => KINDS[r.kind].label },
    { key: 'or_no', label: 'OR Number' },
    { key: 'office', label: 'Office', value: (r) => r.office ?? '—' },
    { key: 'or_date', label: 'OR Date' },
    { key: 'payor', label: 'Payor' },
    { key: 'fund_no', label: 'Fund' },
    { key: 'total', label: 'Total', align: 'right', value: (r) => peso(r.total) },
    { key: 'created_by', label: 'Issued By' },
    { key: 'restored_from', label: 'Restored From' },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '3.5rem' },
];

const busy = ref(false);
const done = async (row) => {
    const ok = await confirm({ title: `Is OR ${row.or_no} right again?`, text: `Check it against the paper copy first. It then leaves this list, and the Audit Log records that you confirmed it.`, confirmText: 'It is right' });
    if (ok) router.post(`/or/restored/${row.id}/done`, {}, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
};
</script>

<template>
    <Head title="Receipts to Enter Again" />

    <PageHeader
        title="Receipts to Enter Again"
        description="The database was restored from an earlier backup. These receipts were made, changed or deleted after it."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Official Receipts', href: '/or' }, { label: 'Receipts to Enter Again' }]"
    />

    <Card title="To put right" icon="clock">
        <Alert v-if="receipts.length" tone="warning" class="mb-4">
            <strong>Enter again:</strong> issue the receipt from its paper copy, typing its own OR number, with the same total. The number is held for it until then, and it leaves this list by itself. If it was cancelled, cancel it after entering it.
            <strong>Change or delete again:</strong> do so, then tick it off here.
        </Alert>
        <DataTable :columns="columns" :rows="receipts" :numbered="false" caption="Receipts to put right after a restore" export-name="receipts-to-enter-again" empty-text="Nothing to enter again.">
            <template #cell-kind="{ row }"><Badge :tone="KINDS[row.kind].tone">{{ KINDS[row.kind].label }}</Badge><Badge v-if="row.is_cancelled" tone="neutral" class="ml-1">Cancelled</Badge></template>
            <template #cell-or_no="{ row }"><span class="font-semibold">{{ row.or_no }}</span></template>
            <template #cell-actions="{ row }"><ActionButton v-if="row.kind !== 'missing'" icon="check" tone="success" :disabled="busy" :label="`OR ${row.or_no} is right again`" @click="done(row)" /></template>
        </DataTable>
    </Card>
</template>
