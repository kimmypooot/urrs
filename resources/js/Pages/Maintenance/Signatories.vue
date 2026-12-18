<script setup>
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import Combobox from '@cscro8/ui/Components/Forms/Combobox.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import DataTable from '@cscro8/ui/Components/UI/DataTable.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import FormModal from '@/Components/Admin/FormModal.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** Signatories: the people reports are prepared and approved by, and the two defaults reports print. */
const props = defineProps({
    signatories: { type: Array, required: true },
    defaults: { type: Object, required: true },
});

const names = computed(() => [{ value: '', label: '— None —' }, ...props.signatories.map((s) => ({ value: s.signat_name, label: `${s.signat_name} — ${s.designation}` }))]);
const defaultsForm = useForm({ prepared_by: props.defaults.prepared_by, approved_by: props.defaults.approved_by });

const editing = ref(null); // null, 'new' or the signatory's id
const form = useForm({ signat_name: '', designation: '', is_bonded: true });
const open = (row = null) => {
    form.reset();
    form.clearErrors();
    if (row) Object.assign(form, { signat_name: row.signat_name, designation: row.designation, is_bonded: Boolean(row.is_bonded) });
    editing.value = row ? row.id : 'new';
};
const close = () => (editing.value = null);
const save = () => (editing.value === 'new' ? form.post('/maintenance/signatories', { preserveScroll: true, onSuccess: close }) : form.put(`/maintenance/signatories/${editing.value}`, { preserveScroll: true, onSuccess: close }));

const remove = async (row) => {
    if (await confirm({ title: `Remove ${row.signat_name}?`, text: 'They will no longer be offered on reports. Past reports are not changed.', tone: 'danger', confirmText: 'Remove' })) {
        form.delete(`/maintenance/signatories/${row.id}`, { preserveScroll: true });
    }
};

const columns = [
    { key: 'signat_name', label: 'Name' },
    { key: 'designation', label: 'Designation' },
    { key: 'imis_user_id', label: 'Source', value: (row) => (row.imis_user_id ? 'IMIS' : 'Typed in') },
    { key: 'is_head', label: 'Office head', value: (row) => (row.is_head ? 'Yes' : '') },
    { key: 'is_bonded', label: 'Bonded', value: (row) => (row.is_bonded ? 'Yes' : 'No') },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '6rem' },
];
</script>

<template>
    <Head title="Signatories" />

    <PageHeader title="Signatories" description="The people reports are prepared and approved by." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Maintenance' }, { label: 'Signatories' }]">
        <template #actions>
            <Button variant="outline" icon="refresh" @click="router.post('/maintenance/signatories/sync', {}, { preserveScroll: true })">Sync from IMIS</Button>
            <Button icon="plus" @click="open()">Add signatory</Button>
        </template>
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-3">
        <Card class="lg:col-span-2">
            <DataTable :columns="columns" :rows="signatories" :numbered="false" caption="Signatories" export-name="signatories" :default-page-size="25">
                <template #cell-actions="{ row }">
                    <div class="flex justify-center gap-1">
                        <ActionButton icon="pencil" tone="primary" :label="`Edit ${row.signat_name}`" @click="open(row)" />
                        <ActionButton icon="trash" tone="danger" :label="`Remove ${row.signat_name}`" @click="remove(row)" />
                    </div>
                </template>
            </DataTable>
        </Card>

        <Card title="Default signatories" description="Printed on reports unless one is chosen on the report.">
            <form class="space-y-4" @submit.prevent="defaultsForm.post('/maintenance/signatories/defaults', { preserveScroll: true })">
                <div>
                    <label for="prepared_by" class="block text-sm font-medium text-text">Prepared by</label>
                    <Combobox id="prepared_by" v-model="defaultsForm.prepared_by" class="mt-1" :options="names" />
                    <p v-if="defaultsForm.errors.prepared_by" class="mt-1 text-sm text-danger-fg">{{ defaultsForm.errors.prepared_by }}</p>
                </div>
                <div>
                    <label for="approved_by" class="block text-sm font-medium text-text">Reviewed and approved by</label>
                    <Combobox id="approved_by" v-model="defaultsForm.approved_by" class="mt-1" :options="names" />
                    <p v-if="defaultsForm.errors.approved_by" class="mt-1 text-sm text-danger-fg">{{ defaultsForm.errors.approved_by }}</p>
                </div>
                <Button type="submit" :disabled="defaultsForm.processing">Save defaults</Button>
            </form>
        </Card>
    </div>

    <FormModal :open="editing !== null" :title="editing === 'new' ? 'Add signatory' : 'Edit signatory'" id="signatory" :processing="form.processing" @close="close" @submit="save">
        <TextInput id="signat_name" v-model="form.signat_name" label="Full Name" required maxlength="150" placeholder="e.g. JUAN D. DELA CRUZ" :error="form.errors.signat_name" class="uppercase" />
        <TextInput id="designation" v-model="form.designation" label="Designation" required maxlength="150" placeholder="e.g. Cashier II" :error="form.errors.designation" />
        <Checkbox id="is_bonded" v-model="form.is_bonded" label="Bonded collecting officer: may be named as the collecting officer on receipts" />
    </FormModal>
</template>
