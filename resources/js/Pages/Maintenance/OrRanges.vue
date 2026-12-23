<script setup>
import { ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import FormModal from '@/Components/Admin/FormModal.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/**
 * OR number ranges: the booklets of numbered forms. Only the active range issues
 * numbers; adding one makes it active, and its counter skips numbers already used.
 */
const props = defineProps({
    ranges: { type: Array, required: true },
    recycled: { type: Object, required: true },
    /** Whose ranges these are; null for an administrator with no office who has not picked one. */
    office: { type: Object, default: null },
});

// Sent with every change, so an office picked in another tab cannot redirect it.
const data = () => ({ office_id: props.office?.id });
const picksOffice = usePage().props.officeView !== null;

const adding = ref(false);
const today = new Date().toISOString().slice(0, 10);
const form = useForm({ range_start: '', range_end: '', received_date: today, source: 'receipt' });
const open = () => {
    form.reset();
    form.clearErrors();
    adding.value = true;
};
const save = () => form.transform((d) => ({ ...d, ...data() })).post('/maintenance/or-ranges', { preserveScroll: true, onSuccess: () => (adding.value = false) });

const span = (r) => r.range_start + (r.range_end ? `–${r.range_end}` : ' onward');
const act = async (r, kind) => {
    const asks = {
        activate: { title: `Activate ${span(r)}?`, text: 'It becomes the only range that issues new numbers, and the current one is switched off.', confirmText: 'Activate', tone: 'primary' },
        delete: { title: `Delete ${span(r)}?`, text: 'Only a range entered by mistake can be deleted. One whose numbers are on receipts is kept.', confirmText: 'Delete', tone: 'danger' },
    };
    if (kind === 'recompute') return router.post(`/maintenance/or-ranges/${r.id}/recompute`, data(), { preserveScroll: true });
    if (!(await confirm(asks[kind]))) return;
    kind === 'activate' ? router.post(`/maintenance/or-ranges/${r.id}/activate`, data(), { preserveScroll: true }) : router.delete(`/maintenance/or-ranges/${r.id}`, { data: data(), preserveScroll: true });
};

const mdy = (iso) => (iso ? iso.slice(5, 7) + '/' + iso.slice(8, 10) + '/' + iso.slice(0, 4) : '—');
const status = (r) => (r.is_active ? (r.is_exhausted ? 'Active · used up' : 'Active') : r.is_exhausted ? 'Used up' : 'Inactive');
const columns = [
    { key: 'range_start', label: 'Range Start', sortable: false },
    { key: 'range_end', label: 'Range End', sortable: false, value: (r) => r.range_end ?? '' },
    { key: 'current_no', label: 'Next No.', sortable: false },
    { key: 'received_date', label: 'Received', sortable: false, value: (r) => mdy(r.received_date) },
    { key: 'source', label: 'Source', sortable: false, value: (r) => (r.source === 'beginning' ? 'Beginning balance' : 'Received from supply') },
    { key: 'status', label: 'Status', sortable: false, value: status },
    { key: 'created_by', label: 'Created By', sortable: false },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '9rem' },
];
</script>

<template>
    <Head title="OR Number Ranges" />

    <PageHeader title="OR Number Ranges" description="The booklets of numbered forms. Only the active range issues numbers." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Maintenance' }, { label: 'OR Number Ranges' }]">
        <template #actions>
            <Button icon="plus" :disabled="!office" @click="open">Add range</Button>
        </template>
    </PageHeader>

    <Alert v-if="!office" tone="warning" class="mb-4">{{ picksOffice ? 'Choose one office at the top of the page to see and add its OR number ranges.' : 'Your account is not placed in an office, so there are no ranges to show. Ask an administrator to set your unit in IMIS.' }}</Alert>
    <Alert v-else-if="picksOffice" tone="info" class="mb-4">These are the ranges of <strong>{{ office.name }}</strong>. To see another office's, choose it at the top of the page.</Alert>

    <Alert v-if="recycled.in_active || recycled.other" tone="info" class="mb-4">
        <strong>{{ recycled.in_active }}</strong> recycled number{{ recycled.in_active === 1 ? '' : 's' }} in the active range will be issued first.
        <template v-if="recycled.other"> {{ recycled.other }} more belong{{ recycled.other === 1 ? 's' : '' }} to other ranges and wait for that range to be activated again.</template>
    </Alert>

    <Card>
        <DataTable :columns="columns" :rows="ranges" :numbered="false" :page-size-select="false" caption="OR number ranges" export-name="or-number-ranges" :default-page-size="25">
            <template #cell-range_start="{ row }"><span class="font-semibold">{{ row.range_start }}</span></template>
            <template #cell-range_end="{ row }">{{ row.range_end ?? '—' }}</template>
            <template #cell-current_no="{ row }">{{ row.is_exhausted ? '—' : row.current_no }}</template>
            <template #cell-received_date="{ row }">{{ mdy(row.received_date) }}</template>
            <template #cell-status="{ row }">
                <Badge :tone="row.is_active ? (row.is_exhausted ? 'warning' : 'success') : 'neutral'">{{ status(row) }}</Badge>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex justify-center gap-1">
                    <ActionButton v-if="!row.is_active && !row.is_exhausted" icon="check" tone="success" :label="`Activate ${span(row)}`" @click="act(row, 'activate')" />
                    <ActionButton icon="refresh" tone="primary" :label="`Recompute the next number of ${span(row)}`" @click="act(row, 'recompute')" />
                    <ActionButton v-if="!row.is_active" icon="trash" tone="danger" :label="`Delete ${span(row)}`" @click="act(row, 'delete')" />
                </div>
            </template>
        </DataTable>
    </Card>

    <FormModal :open="adding" title="Add OR number range" id="range" :processing="form.processing" submit-label="Set as active range" @close="adding = false" @submit="save">
        <TextInput id="range_start" v-model="form.range_start" label="Starting OR Number" required maxlength="10" helper-text="Copy exactly from the first blank form in your batch." :error="form.errors.range_start" />
        <TextInput id="range_end" v-model="form.range_end" label="Ending OR Number (optional)" maxlength="10" helper-text="Lets the system warn before the range runs out." :error="form.errors.range_end" />
        <div>
            <label for="received_date" class="block text-sm font-medium text-text">Date Received</label>
            <DatePicker id="received_date" v-model="form.received_date" type="date" class="mt-1" />
            <p v-if="form.errors.received_date" class="mt-1 text-sm text-danger-fg">{{ form.errors.received_date }}</p>
        </div>
        <div>
            <label for="source" class="block text-sm font-medium text-text">Source</label>
            <Select id="source" v-model="form.source" class="mt-1" :options="[{ value: 'receipt', label: 'Received from supply' }, { value: 'beginning', label: 'Beginning balance' }]" />
            <p class="mt-1 text-xs text-text-muted">Affects how the RAAF report classifies this range.</p>
        </div>
        <Alert tone="warning">The new range becomes the active one at once; the current one stops issuing numbers.</Alert>
    </FormModal>
</template>
