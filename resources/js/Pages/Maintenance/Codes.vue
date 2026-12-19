<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import Combobox from '@cscro8/ui/Components/Forms/Combobox.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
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
 * Account codes: the lines a receipt is made of, each filed under a category (and
 * subcategory) for the Fund Remittance report. A new code offers to get its preset fee.
 */
const props = defineProps({
    codes: { type: Object, required: true },
    filters: { type: Object, required: true },
    funds: { type: Array, required: true },
    categories: { type: Array, required: true },
    subcategories: { type: Array, required: true },
    /** Natures of collection on file, per fund, with their first code and how many they have. */
    natures: { type: Array, default: () => [] },
    /** The numbered series, each with its next code. */
    series: { type: Array, default: () => [] },
    canFees: { type: Boolean, default: false },
});

const fundNo = ref(props.filters.fund_no ?? '');
watch(fundNo, (value) =>
    router.get('/maintenance/codes', { search: props.filters.search || undefined, per_page: props.filters.per_page || undefined, fund_no: value || undefined }, { only: ['codes', 'filters'], preserveState: true, replace: true }),
);

const editing = ref(null); // null, 'new', or the row being edited
const form = useForm({ fund_no: '', code: '', nature: '', category_id: '', subcategory_id: '' });
const subsOf = computed(() => props.subcategories.filter((s) => String(s.category_id) === String(form.category_id)));
watch(() => form.category_id, () => {
    if (!subsOf.value.some((s) => String(s.id) === String(form.subcategory_id))) form.subcategory_id = '';
});

// Adding under a nature whose codes are numbered: the next code is filled in and cannot be changed (the server takes no other).
const tidy = (nature) => nature.trim().replace(/\s+/g, ' ').toUpperCase();
const series = computed(() => (editing.value === 'new' ? props.series.find((s) => s.fund_no === form.fund_no && tidy(s.nature) === tidy(form.nature)) : undefined));
watch(series, (now, before) => {
    if (editing.value !== 'new') return;
    if (now) form.code = now.next; // also when someone else took the number and the page was refreshed
    else if (before) form.code = '';
    if (now?.base === before?.base && now?.fund_no === before?.fund_no) return;
    form.clearErrors('code');
    form.category_id = now?.category_id ?? '';
    // The category watcher clears an unrelated subcategory, so set it after the tick.
    queueMicrotask(() => (form.subcategory_id = now?.subcategory_id ?? ''));
});

const open = (row = null) => {
    form.reset();
    form.clearErrors();
    if (row) Object.assign(form, { fund_no: row.fund_no, code: row.code, nature: row.nature, category_id: row.category_id ?? '', subcategory_id: row.subcategory_id ?? '' });
    editing.value = row ?? 'new';
};
const close = () => (editing.value = null);

const save = () => {
    const adding = editing.value === 'new';
    const created = { fund: form.fund_no, code: form.code.trim().toUpperCase() };
    form.transform((d) => ({ ...d, category_id: d.category_id || null, subcategory_id: d.subcategory_id || null }))[adding ? 'post' : 'put']('/maintenance/codes', {
        preserveScroll: true,
        onSuccess: async () => {
            close();
            // Guided next step: a new code usually needs a preset fee.
            if (adding && props.canFees && (await confirm({ title: 'Account code created', text: `Account code ${created.code} was created. Add a preset fee for it now?`, confirmText: 'Yes, add preset fee', cancelText: 'Not now' }))) {
                router.visit('/maintenance/fees', { data: { prefill_fund: created.fund, prefill_code: created.code } });
            }
        },
    });
};

const remove = async (row) => {
    if (await confirm({ title: `Delete ${row.code}?`, text: `${row.nature} will be removed${row.has_fee ? ', and so will its preset fee' : ''}. A code used on a receipt cannot be deleted.`, tone: 'danger', confirmText: 'Delete' })) {
        router.delete('/maintenance/codes', { data: { fund_no: row.fund_no, code: row.code }, preserveScroll: true });
    }
};

const classification = (row) => [row.category, row.subcategory].filter(Boolean).join(' › ');
const columns = [
    { key: 'fund_no', label: 'Fund', sortable: false },
    { key: 'code', label: 'Code', sortable: false },
    { key: 'nature', label: 'Nature of Collection', sortable: false },
    { key: 'class', label: 'Classification', sortable: false, value: classification },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '6rem' },
];
const fundOptions = computed(() => props.funds.map((f) => ({ value: f.fund_no, label: `${f.fund_no} — ${f.fund_desc}` })));
const natureOptions = computed(() => props.natures.filter((n) => n.fund_no === form.fund_no).map((n) => ({ value: n.nature, label: `${n.nature} (${n.code}${n.codes > 1 ? `, ${n.codes} codes` : ''})` })));
const categoryOptions = computed(() => [{ value: '', label: 'No category' }, ...props.categories.map((c) => ({ value: c.id, label: c.name }))]);
const subOptions = computed(() => [{ value: '', label: subsOf.value.length ? 'Choose a subcategory' : 'None for this category' }, ...subsOf.value.map((s) => ({ value: s.id, label: s.name }))]);
</script>

<template>
    <Head title="Account Codes" />

    <PageHeader title="Account Codes" description="The lines a receipt is made of, and how each is classified for reports." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Maintenance' }, { label: 'Account Codes' }]">
        <template #actions>
            <Button icon="plus" @click="open()">Add code</Button>
        </template>
    </PageHeader>

    <Card>
        <div class="mb-4 max-w-sm">
            <label for="filter-fund" class="mb-1 block text-xs font-medium text-text-muted">Fund</label>
            <Combobox id="filter-fund" v-model="fundNo" :options="[{ value: '', label: 'All funds' }, ...fundOptions]" />
        </div>

        <DataTable :columns="columns" :paginator="codes" :query="filters" url="/maintenance/codes" :only="['codes', 'filters']" :numbered="false" :page-sizes="[10, 25, 50, 100]" :default-page-size="25" row-key="code" caption="Account codes" export-name="account-codes">
            <template #cell-fund_no="{ row }"><Badge tone="info" :title="row.fund_desc">{{ row.fund_no }}</Badge></template>
            <template #cell-code="{ row }"><span class="font-semibold">{{ row.code }}</span></template>
            <template #cell-class="{ row }">
                <span v-if="classification(row)" class="text-sm">{{ classification(row) }}</span>
                <span v-else class="text-text-muted">—</span>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex justify-center gap-1">
                    <ActionButton icon="pencil" tone="primary" :label="`Edit ${row.code}`" @click="open(row)" />
                    <ActionButton icon="trash" tone="danger" :label="`Delete ${row.code}`" @click="remove(row)" />
                </div>
            </template>
        </DataTable>
    </Card>

    <FormModal :open="editing !== null" :title="editing === 'new' ? 'Add account code' : `Edit ${form.code}`" id="code" size="lg" :processing="form.processing" @close="close" @submit="save">
        <template v-if="editing === 'new'">
            <div>
                <label for="code-fund" class="block text-sm font-medium text-text">Fund <span class="text-danger">*</span></label>
                <Combobox id="code-fund" v-model="form.fund_no" class="mt-1" placeholder="Choose a fund" required :options="fundOptions" />
                <p v-if="form.errors.fund_no" class="mt-1 text-sm text-danger-fg">{{ form.errors.fund_no }}</p>
            </div>
            <div>
                <label for="code-nature" class="block text-sm font-medium text-text">Nature of Collection <span class="text-danger">*</span></label>
                <Combobox id="code-nature" v-model="form.nature" class="mt-1" allow-custom maxlength="75" :placeholder="form.fund_no ? 'Search, or type a new one' : 'Choose a fund first'" required :disabled="!form.fund_no" :options="natureOptions" :invalid="Boolean(form.errors.nature)" empty-text="New nature: keep typing" />
                <p v-if="form.errors.nature" class="mt-1 text-sm text-danger-fg">{{ form.errors.nature }}</p>
            </div>
            <TextInput id="code" v-model="form.code" label="Account Code" required maxlength="20" :placeholder="series ? null : 'e.g. 614-14'" :disabled="Boolean(series)" :error="form.errors.code" class="[&_input]:uppercase"
                :helper-text="series ? `Suggested from the existing codes; the last is ${series.last}. It cannot be changed.` : 'No code is suggested for this nature. Type the account code.'" />
        </template>
        <p v-else class="text-sm text-text-muted">Fund {{ form.fund_no }} · code <strong>{{ form.code }}</strong> (cannot be changed)</p>
        <TextInput v-if="editing !== 'new'" id="nature" v-model="form.nature" label="Nature of Collection" required maxlength="75" :error="form.errors.nature" />
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="code-category" class="block text-sm font-medium text-text">Category</label>
                <Select id="code-category" v-model="form.category_id" class="mt-1" :options="categoryOptions" />
            </div>
            <div>
                <label for="code-subcategory" class="block text-sm font-medium text-text">Subcategory</label>
                <Select id="code-subcategory" v-model="form.subcategory_id" class="mt-1" :options="subOptions" :disabled="!subsOf.length" />
            </div>
        </div>
        <p v-if="form.errors.category_id" class="text-sm text-danger-fg">{{ form.errors.category_id }}</p>
        <p class="text-xs text-text-muted">Optional. A code with no category reports under UNCLASSIFIED rather than disappearing.</p>
    </FormModal>
</template>
