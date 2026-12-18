<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import StatusBadge from '@cscro8/ui/Components/UI/StatusBadge.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/**
 * Offices: who issues receipts and with which funds. Offices and the people in them come
 * from IMIS (the unit code), so each office keeps only its own receipts and numbers.
 */
const props = defineProps({
    offices: { type: Array, required: true },
    fundNames: { type: Object, required: true },
    attention: { type: Object, required: true },
    unassigned: { type: Number, required: true },
});

const setup = ref('');
const rows = computed(() => (setup.value ? props.offices.filter((o) => o.setup === setup.value) : props.offices));

const setupLabel = { open: 'Every fund', configured: 'Selected funds', none: 'No funds' };
const columns = [
    { key: 'office_name', label: 'Office' },
    { key: 'imis_code', label: 'IMIS code', value: (o) => o.imis_code ?? '' },
    { key: 'status', label: 'Status' },
    { key: 'funds', label: 'Funds for receipts', sortable: false, value: (o) => (o.setup === 'configured' ? o.fund_list.join(', ') : setupLabel[o.setup]) },
    { key: 'user_count', label: 'Officers', align: 'right' },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '8rem' },
];

const remove = async (o) => {
    if (await confirm({ title: `Delete ${o.office_name}?`, text: 'The office is removed from the lists. An office with officers or issued receipts cannot be deleted; set it to Inactive instead.', tone: 'danger', confirmText: 'Delete' })) {
        router.delete(`/office/${o.id}`);
    }
};
</script>

<template>
    <Head title="Office Management" />

    <PageHeader title="Office Management" description="The offices that issue receipts and the funds each may use." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Administration' }, { label: 'Office Management' }]">
        <template #actions>
            <Button icon="plus" href="/office/create">Add office</Button>
        </template>
    </PageHeader>

    <div class="mb-4 space-y-3">
        <Alert v-if="attention.none" tone="danger">{{ attention.none }} active office{{ attention.none === 1 ? ' has' : 's have' }} no funds selected, so {{ attention.none === 1 ? 'it' : 'they' }} cannot issue new receipts.</Alert>
        <Alert v-if="attention.open" tone="info">{{ attention.open }} office{{ attention.open === 1 ? '' : 's' }} never had funds configured and may use every fund.</Alert>
        <Alert v-if="unassigned" tone="warning">{{ unassigned }} signed-in user{{ unassigned === 1 ? ' has' : 's have' }} no office, so they cannot issue receipts. Set their unit in IMIS, then use <a href="/officers" class="font-semibold underline">Collecting Officers</a>.</Alert>
        <Alert v-if="offices.some((o) => o.needs_details)" tone="info">Offices added from IMIS still need an address and contact details.</Alert>
    </div>

    <Card>
        <div class="mb-4 max-w-xs">
            <label for="setup" class="mb-1 block text-xs font-medium text-text-muted">Funds</label>
            <Select id="setup" v-model="setup" :options="[{ value: '', label: 'All offices' }, { value: 'open', label: 'Every fund (never configured)' }, { value: 'configured', label: 'Selected funds' }, { value: 'none', label: 'No funds selected' }]" />
        </div>

        <DataTable :columns="columns" :rows="rows" :numbered="false" caption="Offices" export-name="offices" :default-page-size="25" empty-text="No offices match.">
            <template #cell-office_name="{ row }">
                <a :href="`/office/${row.id}`" class="font-semibold text-link hover:underline" @click.prevent="router.visit(`/office/${row.id}`)">{{ row.office_name }}</a>
                <Badge v-if="row.needs_details" tone="warning" class="ml-2">Details needed</Badge>
                <Badge v-if="row.is_test" tone="info" class="ml-2">TEST</Badge>
            </template>
            <template #cell-imis_code="{ row }">
                <span v-if="row.imis_code">{{ row.imis_code }}</span>
                <span v-else class="text-warning-fg">Not set</span>
            </template>
            <template #cell-user_count="{ row }"><a href="/officers" class="text-link hover:underline" @click.prevent="router.visit('/officers')">{{ row.user_count }}</a></template>
            <template #cell-status="{ row }"><StatusBadge :status="row.status === 'active' ? 'active' : 'inactive'" :label="row.status === 'active' ? 'Active' : 'Inactive'" /></template>
            <template #cell-funds="{ row }">
                <Badge v-if="row.setup === 'none'" tone="danger">No funds</Badge>
                <span v-else-if="row.setup === 'open'" class="text-text-muted">Every fund</span>
                <div v-else class="flex flex-wrap gap-1">
                    <Badge v-for="f in row.fund_list" :key="f" :tone="f === row.default_fund ? 'success' : 'neutral'" :title="`${fundNames[f] ?? ''}${f === row.default_fund ? ' (default)' : ''}`">{{ f }}</Badge>
                </div>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex justify-center gap-1">
                    <ActionButton icon="eye" tone="neutral" :label="`View ${row.office_name}`" :href="`/office/${row.id}`" />
                    <ActionButton icon="pencil" tone="primary" :label="`Edit ${row.office_name}`" :href="`/office/${row.id}/edit`" />
                    <ActionButton icon="trash" tone="danger" :label="`Delete ${row.office_name}`" @click="remove(row)" />
                </div>
            </template>
        </DataTable>
    </Card>
</template>
