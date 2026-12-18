<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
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

/** Funds: the numbered funds receipts are issued under (legacy Maintenance → Funds). */
defineProps({ funds: { type: Array, required: true } });

const editing = ref(null); // null = closed, 'new' = adding, else the fund number
const form = useForm({ fund_no: '', fund_desc: '', fund_acct: '' });

const open = (fund = null) => {
    form.reset();
    form.clearErrors();
    if (fund) Object.assign(form, { fund_no: fund.fund_no, fund_desc: fund.fund_desc, fund_acct: fund.fund_acct ?? '' });
    editing.value = fund ? fund.fund_no : 'new';
};
const close = () => (editing.value = null);
const options = { preserveScroll: true, onSuccess: close };
const save = () => (editing.value === 'new' ? form.post('/maintenance/funds', options) : form.put(`/maintenance/funds/${editing.value}`, options));

const remove = async (fund) => {
    if (await confirm({ title: `Delete fund ${fund.fund_no}?`, text: `${fund.fund_desc} will be removed. A fund that has receipts or account codes cannot be deleted.`, tone: 'danger', confirmText: 'Delete' })) {
        form.delete(`/maintenance/funds/${fund.fund_no}`, { preserveScroll: true });
    }
};

const columns = [
    { key: 'fund_no', label: 'Fund No.' },
    { key: 'fund_desc', label: 'Description' },
    { key: 'fund_acct', label: 'Account No.', value: (row) => row.fund_acct ?? '' },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '6rem' },
];
</script>

<template>
    <Head title="Funds" />

    <PageHeader title="Funds" description="The numbered funds that receipts are issued under." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Maintenance' }, { label: 'Funds' }]">
        <template #actions>
            <Button icon="plus" @click="open()">Add fund</Button>
        </template>
    </PageHeader>

    <Card>
        <DataTable :columns="columns" :rows="funds" row-key="fund_no" :numbered="false" caption="Funds" export-name="funds" :default-page-size="25">
            <template #cell-actions="{ row }">
                <div class="flex justify-center gap-1">
                    <ActionButton icon="pencil" tone="primary" :label="`Edit fund ${row.fund_no}`" @click="open(row)" />
                    <ActionButton icon="trash" tone="danger" :label="`Delete fund ${row.fund_no}`" @click="remove(row)" />
                </div>
            </template>
        </DataTable>
    </Card>

    <FormModal :open="editing !== null" :title="editing === 'new' ? 'Add fund' : `Edit fund ${editing}`" id="fund" :processing="form.processing" @close="close" @submit="save">
        <TextInput v-if="editing === 'new'" id="fund_no" v-model="form.fund_no" label="Fund No." required maxlength="5" placeholder="e.g. 05" :error="form.errors.fund_no" class="uppercase" />
        <TextInput id="fund_desc" v-model="form.fund_desc" label="Description" required maxlength="75" :error="form.errors.fund_desc" />
        <TextInput id="fund_acct" v-model="form.fund_acct" label="Account No." maxlength="25" placeholder="e.g. 3122-1001-00" :error="form.errors.fund_acct" />
    </FormModal>
</template>
