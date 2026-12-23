<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import Combobox from '@cscro8/ui/Components/Forms/Combobox.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** The audit log: who did what and when, newest first. */
const props = defineProps({
    logs: { type: Object, required: true },
    filters: { type: Object, required: true },
    events: { type: Array, required: true },
    offices: { type: Array, required: true },
});

const event = ref(props.filters.event_type);
const office = ref(props.filters.office);
const from = ref(props.filters.from);
const to = ref(props.filters.to);
const visit = (extra = {}) => router.get('/audit', Object.fromEntries(Object.entries({ search: props.filters.search, event_type: event.value, office: office.value, from: from.value, to: to.value, ...extra }).filter(([, v]) => v)), { preserveScroll: true });
const clear = () => {
    event.value = office.value = from.value = to.value = '';
    router.get('/audit');
};
const eventOptions = computed(() => [{ value: '', label: 'All events' }, ...props.events.map((e) => ({ value: e, label: e }))]);
const officeOptions = computed(() => [{ value: '', label: 'All offices' }, ...props.offices.map((o) => ({ value: o.id, label: o.office_name }))]);

const tone = (e) => (e.startsWith('or_') ? 'info' : e.startsWith('record_') ? 'primary' : e.includes('delete') ? 'danger' : e === 'login' ? 'success' : e === 'pw_reset' ? 'warning' : 'neutral');
const when = (s) => new Date(s.replace(' ', 'T')).toLocaleString('en-US', { month: '2-digit', day: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' });
const pretty = (v) => {
    if (v === null || v === '') return '';
    try { return JSON.stringify(JSON.parse(v), null, 2); } catch { return v; }
};

const columns = [
    { key: 'created_at', label: 'Timestamp', sortable: false, value: (r) => when(r.created_at) },
    { key: 'event_type', label: 'Event', sortable: false },
    { key: 'table_name', label: 'Table', sortable: false, hidden: true, value: (r) => r.table_name ?? '—' }, // drawn under the record
    { key: 'record_key', label: 'Record', sortable: false, value: (r) => r.record_key ?? '—' },
    { key: 'office_name', label: 'Office', sortable: false, value: (r) => r.office_name ?? '—' },
    { key: 'username', label: 'User', sortable: false },
    { key: 'ip_address', label: 'IP', sortable: false, hidden: true, value: (r) => r.ip_address ?? '—' }, // drawn under the user
    { key: 'notes', label: 'Notes', sortable: false, value: (r) => r.notes ?? '' },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '3.5rem' },
];

const open = ref(null);
const query = computed(() => props.filters);
</script>

<template>
    <Head title="Audit Log" />

    <PageHeader title="Audit Log" description="Who did what and when, newest first." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Administration' }, { label: 'Audit Log' }]" />

    <Card>
        <form class="mb-4 grid items-end gap-3 rounded-md bg-surface-muted p-3 sm:grid-cols-2 lg:grid-cols-6" @submit.prevent="visit()">
            <div class="lg:col-span-2"><label for="audit-event" class="mb-1 block text-xs font-medium text-text-muted">Event</label><Combobox id="audit-event" v-model="event" :options="eventOptions" /></div>
            <div v-if="offices.length"><label for="audit-office" class="mb-1 block text-xs font-medium text-text-muted">Office</label><Combobox id="audit-office" v-model="office" :options="officeOptions" /></div>
            <div><label for="audit-from" class="mb-1 block text-xs font-medium text-text-muted">From</label><DatePicker id="audit-from" v-model="from" clearable /></div>
            <div><label for="audit-to" class="mb-1 block text-xs font-medium text-text-muted">To</label><DatePicker id="audit-to" v-model="to" clearable /></div>
            <div class="flex gap-2"><Button type="submit" icon="search">Filter</Button><Button variant="outline" @click="clear">Clear</Button></div>
        </form>

        <DataTable :columns="columns" :paginator="logs" :query="query" url="/audit" :only="['logs', 'filters']" :page-sizes="[25, 50, 100]" :default-page-size="25" :numbered="false" caption="Audit log" export-name="audit-log" empty-text="No audit entries found.">
            <template #cell-event_type="{ row }"><Badge :tone="tone(row.event_type)">{{ row.event_type }}</Badge></template>
            <template #cell-record_key="{ row }"><span class="break-all">{{ row.record_key ?? '—' }}</span><span v-if="row.table_name" class="block text-xs text-text-muted">{{ row.table_name }}</span></template>
            <template #cell-username="{ row }">{{ row.username }}<span v-if="row.ip_address" class="block text-xs text-text-muted">{{ row.ip_address }}</span></template>
            <template #cell-notes="{ row }"><span class="wrap-anywhere">{{ row.notes || '—' }}</span></template>
            <template #cell-actions="{ row }"><ActionButton v-if="row.old_value || row.new_value" icon="eye" tone="primary" label="Show the recorded values" @click="open = row" /></template>
        </DataTable>
    </Card>

    <Modal :open="open !== null" :title="`${open?.event_type} — ${open?.record_key ?? ''}`" size="lg" @close="open = null">
        <div v-if="open" class="grid gap-4 md:grid-cols-2">
            <div><div class="mb-1 text-xs font-semibold uppercase text-text-muted">Before</div><pre class="max-h-80 overflow-auto whitespace-pre-wrap break-words rounded-md bg-surface-muted p-3 text-xs">{{ pretty(open.old_value) || '—' }}</pre></div>
            <div><div class="mb-1 text-xs font-semibold uppercase text-text-muted">After</div><pre class="max-h-80 overflow-auto whitespace-pre-wrap break-words rounded-md bg-surface-muted p-3 text-xs">{{ pretty(open.new_value) || '—' }}</pre></div>
        </div>
        <template #footer><Button variant="outline" @click="open = null">Close</Button></template>
    </Modal>
</template>
