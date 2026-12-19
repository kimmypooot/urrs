<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import Combobox from '@cscro8/ui/Components/Forms/Combobox.vue';
import Switch from '@cscro8/ui/Components/Forms/Switch.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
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
 * Preset fees: the entries in the receipt form's picker. Each rides on an account
 * code; fund 02 fees can bring along the Legal Research and Photo Capture fees.
 */
const props = defineProps({
    fees: { type: Object, required: true },
    filters: { type: Object, required: true },
    funds: { type: Array, required: true },
    codes: { type: Array, required: true },
    /** The numbered series a new code may continue, each with its next code. */
    series: { type: Array, default: () => [] },
    categories: { type: Array, required: true },
    subcategories: { type: Array, required: true },
    additionalFund: { type: String, required: true },
    prefill: { type: Object, default: null },
});

const fundFilter = ref(props.filters.fund_no ?? '');
watch(fundFilter, (value) =>
    router.get('/maintenance/fees', { search: props.filters.search || undefined, per_page: props.filters.per_page || undefined, fund_no: value || undefined }, { only: ['fees', 'filters'], preserveState: true, replace: true }),
);

const editing = ref(null); // null, 'new', or the fee being edited
const form = useForm({
    fund_no: '', code: '', new_code: false, nature: '', shrt_desc: '', or_description: '', amount: '0.00', need_payee: false, allow_multiple_copies: true,
    with_legal_research: false, with_photo_capture: false, category_id: '', subcategory_id: '',
});
const subsOf = computed(() => props.subcategories.filter((s) => String(s.category_id) === String(form.category_id)));
watch(() => form.category_id, () => {
    if (!subsOf.value.some((s) => String(s.id) === String(form.subcategory_id))) form.subcategory_id = '';
});

const NEW = '+new'; // the list entry for the series' next code; no account code can be this
const codesOfFund = computed(() => props.codes.filter((c) => c.fund_no === form.fund_no));
const codesOfNature = computed(() => codesOfFund.value.filter((c) => !form.nature || c.nature === form.nature));
const series = computed(() => props.series.find((s) => s.fund_no === form.fund_no && s.nature === form.nature.trim()));
const classifyAs = (row) => {
    form.category_id = row.category_id ?? '';
    // The category watcher clears an unrelated subcategory, so set it after the tick.
    queueMicrotask(() => (form.subcategory_id = row.subcategory_id ?? ''));
};
const chooseCode = (code) => {
    form.clearErrors('code');
    form.new_code = code === NEW;
    form.code = form.new_code ? series.value.next : code;
    // A new code starts with the classification of the code its series is under.
    const row = codesOfFund.value.find((c) => c.code === (form.new_code ? series.value.base : code));
    if (row) {
        form.nature = row.nature;
        classifyAs(row);
    }
};
// Someone else took the number and the page was refreshed: follow the series to its next one.
watch(() => series.value?.next, (next) => {
    if (form.new_code && next) form.code = next;
});
const chooseNature = (nature) => {
    form.nature = nature;
    const only = codesOfNature.value.length === 1 ? codesOfNature.value[0].code : '';
    chooseCode(series.value ? NEW : only);
};
const chooseFund = (fund) => {
    form.fund_no = fund;
    form.nature = '';
    form.code = '';
    form.new_code = false;
    form.clearErrors('code');
    if (fund !== props.additionalFund) form.with_legal_research = form.with_photo_capture = false;
};

const open = (fee = null, preset = null) => {
    form.reset();
    form.clearErrors();
    if (fee) {
        Object.assign(form, {
            fund_no: fee.fund_no, code: fee.code, nature: fee.nature, shrt_desc: fee.shrt_desc, or_description: fee.or_description ?? '', amount: Number(fee.amount).toFixed(2),
            need_payee: !!fee.need_payee, allow_multiple_copies: !!fee.allow_multiple_copies, with_legal_research: !!fee.with_legal_research,
            with_photo_capture: !!fee.with_photo_capture, category_id: fee.category_id ?? '',
        });
        queueMicrotask(() => (form.subcategory_id = fee.subcategory_id ?? ''));
    } else if (preset) {
        form.fund_no = preset.fund_no;
        chooseCode(preset.code);
    }
    editing.value = fee ?? 'new';
};
const close = () => (editing.value = null);

// Arrived from a freshly created account code: open the Add window with it loaded.
onMounted(() => props.prefill && open(null, props.prefill));

const save = () =>
    form.transform((d) => ({ ...d, category_id: d.category_id || null, subcategory_id: d.subcategory_id || null }))[editing.value === 'new' ? 'post' : 'put']('/maintenance/fees', { preserveScroll: true, onSuccess: close });

const remove = async (fee) => {
    if (await confirm({ title: `Delete the preset fee for ${fee.code}?`, text: `"${fee.shrt_desc}" will no longer be offered on the receipt form. The account code stays.`, tone: 'danger', confirmText: 'Delete' })) {
        router.delete('/maintenance/fees', { data: { fund_no: fee.fund_no, code: fee.code }, preserveScroll: true });
    }
};

const peso = (n) => '₱ ' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const columns = [
    { key: 'fund_no', label: 'Fund', sortable: false },
    { key: 'code', label: 'Code', sortable: false },
    { key: 'shrt_desc', label: 'Picker Label', sortable: false },
    { key: 'nature', label: 'Nature of Collection', sortable: false },
    { key: 'amount', label: 'Amount', sortable: false, align: 'right', value: (row) => (Number(row.amount) > 0 ? peso(row.amount) : 'Variable') },
    { key: 'options', label: 'Options', sortable: false, value: (row) => optionsOf(row).join(', ') },
    { key: 'actions', label: '', sortable: false, export: false, align: 'center', width: '6rem' },
];
const optionsOf = (row) => [
    row.need_payee ? 'Payee names' : null,
    row.allow_multiple_copies ? null : '1 copy only',
    row.with_legal_research ? '+ Legal Research' : null,
    row.with_photo_capture ? '+ Photo Capture' : null,
].filter(Boolean);

const fundOptions = computed(() => props.funds.map((f) => ({ value: f.fund_no, label: `${f.fund_no} — ${f.fund_desc}` })));
const natureOptions = computed(() => {
    const codesOf = new Map();
    codesOfFund.value.forEach((c) => codesOf.set(c.nature, [...(codesOf.get(c.nature) ?? []), c.code]));
    return [...codesOf].map(([nature, codes]) => ({ value: nature, label: `${nature} (${codes.length === 1 ? codes[0] : `${codes[0]}, ${codes.length} codes`})` }));
});
const codeOptions = computed(() => [
    ...(series.value ? [{ value: NEW, label: `New code: ${series.value.next} (suggested)` }] : []),
    ...codesOfNature.value.map((c) => ({ value: c.code, label: `${c.code} — ${c.fee ? `${c.fee} (has a fee: saving updates it)` : c.nature}` })),
]);
const descriptionMax = computed(() => (form.code.trim().startsWith('613') ? 86 : 100));
const categoryOptions = computed(() => [{ value: '', label: 'No category' }, ...props.categories.map((c) => ({ value: c.id, label: c.name }))]);
const subOptions = computed(() => [{ value: '', label: subsOf.value.length ? 'Choose a subcategory' : 'None for this category' }, ...subsOf.value.map((s) => ({ value: s.id, label: s.name }))]);
</script>

<template>
    <Head title="Preset Fees" />

    <PageHeader title="Preset Fees" description="The entries offered on the Issue Official Receipt form." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Maintenance' }, { label: 'Preset Fees' }]">
        <template #actions>
            <Button icon="plus" @click="open()">Add preset fee</Button>
        </template>
    </PageHeader>

    <Card>
        <div class="mb-4 max-w-sm">
            <label for="filter-fund" class="mb-1 block text-xs font-medium text-text-muted">Fund</label>
            <Combobox id="filter-fund" v-model="fundFilter" :options="[{ value: '', label: 'All funds' }, ...fundOptions]" />
        </div>

        <DataTable :columns="columns" :paginator="fees" :query="filters" url="/maintenance/fees" :only="['fees', 'filters']" :numbered="false" :page-sizes="[10, 25, 50, 100]" :default-page-size="25" row-key="code" caption="Preset fees" export-name="preset-fees">
            <template #cell-fund_no="{ row }"><Badge tone="info">{{ row.fund_no }}</Badge></template>
            <template #cell-code="{ row }"><span class="font-semibold">{{ row.code }}</span></template>
            <template #cell-amount="{ row }">
                <span v-if="Number(row.amount) > 0" class="whitespace-nowrap font-semibold">{{ peso(row.amount) }}</span>
                <span v-else class="text-text-muted">Variable</span>
            </template>
            <template #cell-options="{ row }">
                <div class="flex flex-wrap gap-1">
                    <Badge v-for="o in optionsOf(row)" :key="o" tone="neutral">{{ o }}</Badge>
                    <span v-if="!optionsOf(row).length" class="text-text-muted">—</span>
                </div>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex justify-center gap-1">
                    <ActionButton icon="pencil" tone="primary" :label="`Edit the fee for ${row.code}`" @click="open(row)" />
                    <ActionButton icon="trash" tone="danger" :label="`Delete the fee for ${row.code}`" @click="remove(row)" />
                </div>
            </template>
        </DataTable>
    </Card>

    <FormModal :open="editing !== null" :title="editing === 'new' ? 'Add preset fee' : `Edit preset fee — ${form.code}`" id="fee" size="lg" :processing="form.processing" @close="close" @submit="save">
        <template v-if="editing === 'new'">
            <div>
                <label for="fee-fund" class="block text-sm font-medium text-text">Fund <span class="text-danger">*</span></label>
                <Combobox id="fee-fund" :model-value="form.fund_no" class="mt-1" placeholder="Choose a fund" required :options="fundOptions" @update:model-value="chooseFund" />
            </div>
            <div>
                <label for="fee-nature" class="block text-sm font-medium text-text">Nature of Collection <span class="text-danger">*</span></label>
                <Combobox id="fee-nature" :model-value="form.nature" class="mt-1" :placeholder="form.fund_no ? 'Search by nature or code' : 'Choose a fund first'" required :disabled="!form.fund_no" :options="natureOptions" @update:model-value="chooseNature" />
            </div>
            <!-- One field for the code: the suggested one, locked, or the list of existing codes. -->
            <div v-if="form.new_code && series">
                <TextInput id="fee-new-code" v-model="form.code" label="Account Code" disabled :error="form.errors.code"
                    :helper-text="`New code, suggested from the existing ones; the last is ${series.last}. It cannot be changed, and is created when you save.`" />
                <button type="button" class="mt-1 text-sm text-link hover:underline" @click="chooseCode('')">Use an existing code instead</button>
            </div>
            <div v-else>
                <label for="fee-code" class="block text-sm font-medium text-text">Account Code <span class="text-danger">*</span></label>
                <Combobox id="fee-code" :model-value="form.code" class="mt-1" :placeholder="form.fund_no ? 'Choose an account code' : 'Choose a fund first'" required :disabled="!form.fund_no" :options="codeOptions" @update:model-value="chooseCode" />
                <p v-if="form.errors.code" class="mt-1 text-sm text-danger-fg">{{ form.errors.code }}</p>
                <p v-if="form.nature && !series" class="mt-1 text-xs text-text-muted">No reliable numbering pattern to suggest a new code from. Choose an existing code, or add one in Account Codes.</p>
                <p v-else class="mt-1 text-xs text-text-muted">A code that already has a fee is updated, not duplicated.</p>
            </div>
        </template>
        <template v-else>
            <p class="text-sm text-text-muted">Fund {{ form.fund_no }} · code <strong>{{ form.code }}</strong> (cannot be changed)</p>
            <TextInput id="nature" v-model="form.nature" label="Nature of Collection" required maxlength="75" helper-text="Updates the account code description used on official receipts." :error="form.errors.nature" />
        </template>
        <TextInput id="shrt_desc" v-model="form.shrt_desc" label="Short Description / Picker Label" required maxlength="30" :error="form.errors.shrt_desc" />
        <FormGroup id="or_description" label="OR Description (Default)" :error="form.errors.or_description">
            <Textarea id="or_description" v-model="form.or_description" :rows="2" :maxlength="descriptionMax" :invalid="Boolean(form.errors.or_description)" />
            <p class="mt-1 text-xs text-text-muted">Fills the description on new receipts; it can still be changed on each one. Leave blank to use the Picker Label. Receipts already issued are not changed.</p>
            <p v-if="form.or_description.length > 42" class="mt-1 text-xs text-warning-fg">The LX-300 printer fits about 42 characters. Longer text may be cut on its printout.</p>
        </FormGroup>
        <TextInput id="amount" v-model="form.amount" type="number" label="Preset Amount" step="0.01" min="0" helper-text="0.00 means the amount is entered on each receipt." :error="form.errors.amount" />
        <Switch id="need_payee" v-model="form.need_payee" label="Require individual payee names" description="For training programs and group registrations where each name must appear on the receipt. No effect on 613-series codes." />
        <Switch id="allow_multiple_copies" v-model="form.allow_multiple_copies" label="Allow multiple copies" description="Off fixes Copies at 1 for this fee on the receipt form; a receipt asking for more is refused. Receipts already issued are not changed." />
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="fee-category" class="block text-sm font-medium text-text">Category</label>
                <Select id="fee-category" v-model="form.category_id" class="mt-1" :options="categoryOptions" />
            </div>
            <div>
                <label for="fee-subcategory" class="block text-sm font-medium text-text">Subcategory</label>
                <Select id="fee-subcategory" v-model="form.subcategory_id" class="mt-1" :options="subOptions" :disabled="!subsOf.length" />
            </div>
        </div>
        <p v-if="form.errors.category_id" class="text-sm text-danger-fg">{{ form.errors.category_id }}</p>
        <div v-if="form.fund_no === additionalFund" class="space-y-3 rounded-md bg-surface-muted p-3">
            <p class="text-xs text-text-muted">Fund {{ additionalFund }} fees can bring along these fees, added to the receipt automatically:</p>
            <Switch id="with_legal_research" v-model="form.with_legal_research" label="With Legal Research Fee" description="Adds 628-06-01 to the receipt." />
            <Switch id="with_photo_capture" v-model="form.with_photo_capture" label="With Photo Capture Fee" description="Adds 680 to the receipt." />
        </div>
    </FormModal>
</template>
