<script setup>
import { computed, ref } from 'vue';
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
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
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

const quantity = computed(() => (/^\d+$/.test(form.range_start.trim()) && /^\d+$/.test(form.range_end.trim()) ? Number(form.range_end) - Number(form.range_start) + 1 : 0));

const span = (r) => `${r.range_start}–${r.range_end}`;
const count = (n) => Number(n).toLocaleString('en-PH');
// The oldest record when there are two, as issuing does.
const active = computed(() => props.ranges.filter((r) => r.is_active).at(-1) ?? null);

// Activating: what it changes is shown first, and the server is told which range this page showed as active.
const choosing = ref(null);
const choice = useForm({ reason: '' });
const choose = (r) => {
    choice.reset();
    choice.clearErrors();
    choosing.value = r;
};
const activate = () =>
    choice
        .transform((d) => ({ ...d, ...data(), active_id: active.value?.id ?? null }))
        .post(`/maintenance/or-ranges/${choosing.value.id}/activate`, { preserveScroll: true, onSuccess: () => (choosing.value = null) });

const recompute = (r) => router.post(`/maintenance/or-ranges/${r.id}/recompute`, data(), { preserveScroll: true });
const remove = async (r) => {
    if (await confirm({ title: `Delete ${span(r)}?`, text: 'Only a range entered by mistake can be deleted. One whose numbers are on receipts is kept.', confirmText: 'Delete', tone: 'danger' })) {
        router.delete(`/maintenance/or-ranges/${r.id}`, { data: data(), preserveScroll: true });
    }
};

const mdy = (iso) => (iso ? iso.slice(5, 7) + '/' + iso.slice(8, 10) + '/' + iso.slice(0, 4) : '—');
const status = (r) => (r.is_active ? (r.remaining ? 'Active' : 'Active · used up') : r.remaining ? 'Available' : 'Used up');
const columns = [
    { key: 'range_start', label: 'Range Start', sortable: false },
    { key: 'range_end', label: 'Range End', sortable: false },
    { key: 'quantity', label: 'Quantity', sortable: false, align: 'right', value: (r) => count(r.quantity) },
    { key: 'remaining', label: 'Remaining', sortable: false, align: 'right', value: (r) => count(r.remaining) },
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
            <template #cell-current_no="{ row }">{{ row.remaining ? row.current_no : '—' }}</template>
            <template #cell-received_date="{ row }">{{ mdy(row.received_date) }}</template>
            <template #cell-status="{ row }">
                <Badge :tone="row.is_active ? (row.remaining ? 'success' : 'warning') : 'neutral'">{{ status(row) }}</Badge>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex justify-center gap-1">
                    <ActionButton v-if="!row.is_active && row.remaining" icon="check" tone="success" :label="`Activate ${span(row)}`" @click="choose(row)" />
                    <ActionButton icon="refresh" tone="primary" :label="`Recompute the next number of ${span(row)}`" @click="recompute(row)" />
                    <ActionButton v-if="!row.is_active" icon="trash" tone="danger" :label="`Delete ${span(row)}`" @click="remove(row)" />
                </div>
            </template>
        </DataTable>
    </Card>

    <FormModal :open="adding" title="Add OR number range" id="range" :processing="form.processing" submit-label="Save range" @close="adding = false" @submit="save">
        <TextInput id="range_start" v-model="form.range_start" label="Starting OR Number" required maxlength="10" helper-text="Copy exactly from the first blank form in your batch." :error="form.errors.range_start" />
        <TextInput id="range_end" v-model="form.range_end" label="Ending OR Number" required maxlength="10" :helper-text="quantity > 0 ? `${count(quantity)} numbers in this range.` : 'Copy exactly from the last blank form in your batch.'" :error="form.errors.range_end" />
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
        <Alert tone="info">The range is saved for later. The active range goes on issuing numbers until you activate another.</Alert>
    </FormModal>

    <FormModal :open="choosing !== null" title="Activate OR number range" id="activate" :processing="choice.processing" submit-label="Activate range" @close="choosing = null" @submit="activate">
        <dl v-if="choosing" class="grid grid-cols-[8rem_1fr] gap-y-2 text-sm">
            <dt class="text-text-muted">Office</dt>
            <dd class="text-text">{{ office?.name }}</dd>
            <dt class="text-text-muted">Activate</dt>
            <dd class="font-semibold text-text">{{ span(choosing) }} <span class="font-normal text-text-muted">({{ count(choosing.remaining) }} of {{ count(choosing.quantity) }} left)</span></dd>
            <dt class="text-text-muted">In use now</dt>
            <dd class="text-text">
                <template v-if="active">{{ span(active) }} <span class="text-text-muted">({{ count(active.remaining) }} left)</span></template>
                <template v-else>None</template>
            </dd>
        </dl>
        <Alert tone="warning">New receipts will be numbered from this range only. Check that it matches the forms in the printer.</Alert>
        <FormGroup v-if="active?.remaining || choice.errors.reason" id="activate-reason" label="Reason for leaving a range that still has numbers" :error="choice.errors.reason" required>
            <Textarea id="activate-reason" v-model="choice.reason" :rows="2" :maxlength="255" :invalid="Boolean(choice.errors.reason)" required />
        </FormGroup>
    </FormModal>
</template>
