<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import Combobox from '@cscro8/ui/Components/Forms/Combobox.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/**
 * Collecting officers: who holds a URRS role, kept in step with IMIS both ways.
 * A role or an office move made here is sent to IMIS, which records it.
 */
const props = defineProps({
    officers: { type: Array, required: true },
    offices: { type: Array, required: true },
    roles: { type: Array, required: true },
    error: { type: String, default: null },
    connected: { type: Boolean, required: true },
});

const columns = [
    { key: 'name', label: 'Name' },
    { key: 'position', label: 'Position' },
    { key: 'office_name', label: 'Office (IMIS)', value: (o) => o.office_name ?? '' },
    { key: 'role', label: 'Role' },
    { key: 'last_login_at', label: 'Last sign-in', value: (o) => o.last_login_at ?? '' },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '8rem' },
];
const officeOptions = props.offices.map((o) => ({ value: String(o.id), label: o.name }));

const sync = () => router.post('/officers/sync', {}, { preserveScroll: true });
const setRole = (officer, code) => router.put(`/officers/${officer.id}/role`, { role_code: code }, { preserveScroll: true });

const changeRole = async (officer, code) => {
    if (code && code !== officer.role_code && await confirm({ title: `Make ${officer.name} a ${props.roles.find((r) => r.value === code).label}?`, text: 'This changes their access in IMIS.', confirmText: 'Change role' })) {
        setRole(officer, code);
    }
};
const remove = async (officer) => {
    if (await confirm({ title: `Remove ${officer.name}'s URRS access?`, text: 'They can no longer sign in to URRS. Receipts they issued are kept.', tone: 'danger', confirmText: 'Remove access' })) {
        setRole(officer, null);
    }
};

const search = ref('');
const found = ref([]);
const searchError = ref('');
const newRole = ref('collecting-officer');
let timer;
const lookUp = () => {
    clearTimeout(timer);
    searchError.value = '';
    if (search.value.trim().length < 2) {
        found.value = [];
        return;
    }
    timer = setTimeout(async () => {
        const res = await fetch(`/officers/staff?search=${encodeURIComponent(search.value.trim())}`, { headers: { Accept: 'application/json' } });
        const json = await res.json();
        found.value = res.ok ? json.data : [];
        searchError.value = res.ok ? '' : json.message;
    }, 300);
};
const give = (person) => {
    router.put(`/officers/${person.id}/role`, { role_code: newRole.value }, { preserveScroll: true, onSuccess: () => { search.value = ''; found.value = []; } });
};

const moving = ref(null);
const move = useForm({ to_unit_id: '', effective_date: '', order_number: '', remarks: '' });
const startMove = (officer) => {
    moving.value = officer;
    move.reset();
    move.clearErrors();
};
const submitMove = () => move.post(`/officers/${moving.value.id}/reassign`, { preserveScroll: true, onSuccess: () => { moving.value = null; } });
</script>

<template>
    <Head title="Collecting Officers" />

    <PageHeader title="Collecting Officers" description="Who may issue receipts, and for which office. IMIS and URRS are kept in step both ways." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Administration' }, { label: 'Collecting Officers' }]">
        <template #actions>
            <Button icon="refresh" variant="outline" :disabled="!connected" @click="sync">Sync with IMIS</Button>
        </template>
    </PageHeader>

    <div class="mb-4 space-y-3">
        <Alert v-if="!connected" tone="warning">IMIS is not connected for officer management. Set IMIS_API_URL and IMIS_API_TOKEN.</Alert>
        <Alert v-else-if="error" tone="danger">{{ error }}</Alert>
        <Alert v-if="officers.some((o) => !o.office_known)" tone="info">Some officers are in an office URRS does not have yet. Use Sync with IMIS to add it.</Alert>
    </div>

    <Card v-if="connected" title="Give someone a URRS role" description="Search IMIS staff by name or username." class="mb-4">
        <div class="flex flex-wrap items-end gap-3">
            <div class="w-full max-w-sm"><TextInput id="search" v-model="search" label="Staff" placeholder="At least two letters" @update:model-value="lookUp" /></div>
            <div class="w-full max-w-xs">
                <label for="new_role" class="mb-1 block text-xs font-medium text-text-muted">Role</label>
                <Select id="new_role" v-model="newRole" :options="roles" />
            </div>
        </div>
        <p v-if="searchError" class="mt-2 text-sm text-danger-fg">{{ searchError }}</p>
        <ul v-if="found.length" class="mt-3 divide-y divide-border text-sm">
            <li v-for="p in found" :key="p.id" class="flex items-center justify-between gap-3 py-2">
                <span><strong>{{ p.name }}</strong> <span class="text-text-muted">{{ p.username }} · {{ p.position || 'No position' }} · {{ p.office_name || 'No office' }}</span></span>
                <Badge v-if="p.role" tone="neutral">{{ p.role }}</Badge>
                <Button v-else size="sm" @click="give(p)">Give role</Button>
            </li>
        </ul>
    </Card>

    <Card v-if="moving" :title="`Reassign ${moving.name}`" :description="`Now in ${moving.office_name ?? 'no office'}. This is recorded in IMIS as a reassignment.`" class="mb-4">
        <form class="grid gap-4 md:grid-cols-2" @submit.prevent="submitMove">
            <div>
                <label for="to_unit_id" class="mb-1 block text-xs font-medium text-text-muted">New office</label>
                <Combobox id="to_unit_id" v-model="move.to_unit_id" placeholder="Choose an office" :options="officeOptions" />
                <p v-if="move.errors.to_unit_id" class="mt-1 text-sm text-danger-fg">{{ move.errors.to_unit_id }}</p>
            </div>
            <div>
                <label for="effective_date" class="mb-1 block text-xs font-medium text-text-muted">Effective date</label>
                <DatePicker id="effective_date" v-model="move.effective_date" required />
                <p v-if="move.errors.effective_date" class="mt-1 text-sm text-danger-fg">{{ move.errors.effective_date }}</p>
            </div>
            <TextInput id="order_number" v-model="move.order_number" label="Order number" maxlength="100" :error="move.errors.order_number" />
            <div>
                <label for="remarks" class="mb-1 block text-xs font-medium text-text-muted">Remarks</label>
                <Textarea id="remarks" v-model="move.remarks" :rows="2" maxlength="2000" />
            </div>
            <div class="flex gap-2 md:col-span-2">
                <Button type="submit" :disabled="move.processing || !move.to_unit_id || !move.effective_date">Record reassignment</Button>
                <Button variant="outline" type="button" @click="moving = null">Cancel</Button>
            </div>
        </form>
    </Card>

    <Card>
        <DataTable :columns="columns" :rows="officers" :numbered="false" caption="Collecting officers" export-name="collecting-officers" :default-page-size="25" empty-text="No one holds a URRS role in IMIS yet.">
            <template #cell-office_name="{ row }">
                {{ row.office_name ?? (row.role_code === 'administrator' ? 'Not tied to an office' : 'No office') }}
                <Badge v-if="!row.office_known" tone="warning" class="ml-2">Not in URRS</Badge>
            </template>
            <template #cell-role="{ row }">
                <div class="w-52"><Select :id="`role-${row.id}`" :model-value="row.role_code" :options="roles" @update:model-value="(code) => changeRole(row, code)" /></div>
            </template>
            <template #cell-last_login_at="{ row }">{{ row.last_login_at ?? 'Never' }}</template>
            <template #cell-actions="{ row }">
                <div class="flex justify-center gap-1">
                    <ActionButton icon="building" tone="primary" :label="`Reassign ${row.name}`" @click="startMove(row)" />
                    <ActionButton icon="trash" tone="danger" :label="`Remove ${row.name}'s access`" @click="remove(row)" />
                </div>
            </template>
        </DataTable>
    </Card>
</template>
