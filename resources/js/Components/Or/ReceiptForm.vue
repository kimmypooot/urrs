<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import Combobox from '@cscro8/ui/Components/Forms/Combobox.vue';
import Radio from '@cscro8/ui/Components/Forms/Radio.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import { useDescribedBy } from '@cscro8/ui/Utils/fieldDescriptions';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
/**
 * The receipt form, shared by Issue and Edit. The server re-checks every rule
 * (it cannot be bypassed here). Picking an account code fills the
 * line from its preset fee: its description, and as the amount the price
 * times the copies, and a 613-series description carries "(N copies)".
 */
const props = defineProps({
    form: { type: Object, required: true },
    funds: { type: Array, required: true },
    modes: { type: Array, required: true },
    signatories: { type: Array, required: true },
    banks: { type: Array, default: () => [] },
    payeeNames: { type: Array, default: () => [] },
    /** Issuing: the number the receipt will get when the OR number is left blank. Editing: null. */
    autoNumber: { type: String, default: null },
    issuing: { type: Boolean, default: false },
    /** The latest OR date allowed. */
    today: { type: String, default: null },
});

defineEmits(['submit']);

const form = props.form;

const catalog = ref({});
const orNoLocked = ref(true);
const orNoDescribedBy = useDescribedBy('or_no');
const is613 = (code) => /^613/.test((code ?? '').trim());

async function loadCodes() {
    if (!form.fund_no) { catalog.value = {}; return; }
    const response = await fetch(`/or/codes?fund_no=${encodeURIComponent(form.fund_no)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    catalog.value = Object.fromEntries((await response.json()).map((c) => [c.code, c]));
}
onMounted(loadCodes);

const orNoHelp = computed(() => {
    if (!props.issuing) return orNoLocked.value ? 'Change the number only when needed.' : 'It must not belong to another receipt. The change is recorded in the Audit Log.';
    return orNoLocked.value ? 'Assigned automatically when you save: a recycled number first, then the active range.' : 'It must be an unused number in the active range. The change is recorded in the Audit Log.';
});
const savedOrNo = form.or_no;
// Locked, an issue form sends no number at all: the server assigns it.
const shownOrNo = computed(() => (props.issuing && orNoLocked.value ? (props.autoNumber ?? '') : form.or_no));
async function unlockOrNo() {
    orNoLocked.value = false;
    if (props.issuing) {
        form.or_no = props.autoNumber ?? '';
        form.or_no_manual = true;
    }
    await nextTick();
    const input = document.getElementById('or_no');
    input?.focus();
    input?.select();
}
function lockOrNo() {
    orNoLocked.value = true;
    form.or_no = props.issuing ? '' : savedOrNo;
    if (props.issuing) form.or_no_manual = false;
    form.clearErrors('or_no');
}
// Another office numbers from its own range.
watch(() => form.office_id, () => props.issuing && lockOrNo());

// Lines belong to a fund's account codes: a new receipt starts over when the fund changes.
const fundChanged = (value) => {
    form.fund_no = value;
    if (props.issuing) form.items = [blankLine()];
    loadCodes();
};

const codeOptions = (line) => {
    const list = Object.values(catalog.value).map((c) => ({ value: c.code, label: `${c.code} — ${c.shrt_desc || c.nature}` }));
    // A saved line keeps its code even if the fund's list does not carry it now.
    return line.code && !catalog.value[line.code] ? [{ value: line.code, label: `${line.code} — ${line.nature}` }, ...list] : list;
};

// The office's active signatories; a saved receipt keeps its officer even if no longer listed.
const officerOptions = computed(() => {
    const names = [...new Set(props.signatories.map((n) => n.toUpperCase()))];
    const current = (form.col_off ?? '').trim();
    if (current && !names.includes(current.toUpperCase())) names.unshift(current);
    return names.map((n) => ({ value: n, label: n }));
});

const copies = (qty) => ` (${qty} cop${qty === 1 ? 'y' : 'ies'})`;
/** The description a fee fills in: its default OR description, else its picker label. */
const autoText = (code, qty) => {
    const base = catalog.value[code]?.descript ?? '';
    return base && is613(code) ? base + copies(qty) : base;
};

function pickCode(line, code) {
    const c = catalog.value[code];
    const typed = (line.descript ?? '').trim();
    const wasFilled = typed === autoText(line.code, line.qty);
    line.code = code;
    line.origin = 'user';
    if (!c) return;
    line.nature = c.nature;
    line.qty = 1;
    // A code with no fee has nothing to fill in: what the person typed stays, what another fee filled in goes.
    const text = autoText(code, 1);
    if (text || wasFilled) line.descript = text;
    if (c.price > 0) line.amount = c.price.toFixed(2);
}

function setQty(line, value) {
    const c = catalog.value[line.code];
    line.qty = Math.max(1, parseInt(value) || 1);
    if (c?.price > 0) line.amount = (line.qty * c.price).toFixed(2);
    // Only the copy count follows Copies; the words, typed or filled in, are left alone.
    const words = (line.descript ?? '').replace(/\s*\(\d+ cop(?:y|ies)\)$/i, '');
    if (is613(line.code) && words) line.descript = words + copies(line.qty);
}

const blankLine = () => ({ code: '', nature: '', descript: '', amount: '', origin: 'user', qty: 1 });
const addLine = () => form.items.push(blankLine());
const removeLine = (i) => form.items.splice(i, 1);

const total = computed(() => form.items.reduce((sum, i) => sum + (parseFloat(i.amount) || 0), 0));
const peso = (amount) => '₱ ' + Number(amount).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

// Participant names belong to fees that ask for them (not the 613 series, which is copies).
const takesNames = computed(() => form.items.some((i) => catalog.value[i.code]?.need_payee && !is613(i.code)) || form.payees.length > 0);

const mode = computed(() => Number(form.trans_type));
</script>

<template>
    <form id="receipt-form" class="space-y-4" @submit.prevent="$emit('submit')">
        <Alert v-if="Object.keys(form.errors).length" tone="danger" title="Please check the form">
            <ul class="list-disc pl-5"><li v-for="(message, key) in form.errors" :key="key">{{ message }}</li></ul>
        </Alert>

        <Card title="Receipt Information" icon="documentText">
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <FormGroup id="or_no" label="OR Number" :helper-text="orNoHelp" :error="form.errors.or_no" required>
                        <div class="relative">
                            <input
                                id="or_no"
                                type="text"
                                inputmode="numeric"
                                autocomplete="off"
                                maxlength="10"
                                :value="shownOrNo"
                                :readonly="orNoLocked"
                                :required="!orNoLocked"
                                :aria-invalid="Boolean(form.errors.or_no)"
                                :aria-describedby="orNoDescribedBy"
                                class="form-control block w-full py-2 pr-9 pl-3 font-semibold"
                                :style="orNoLocked ? { backgroundColor: 'var(--color-surface-muted)' } : { borderColor: 'var(--color-warning)' }"
                                @input="form.or_no = $event.target.value"
                            />
                            <Icon :name="orNoLocked ? 'lock' : 'pencil'" size="sm" class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-text-muted" />
                        </div>
                    </FormGroup>
                    <p v-if="!orNoLocked" role="status" class="mt-1 flex items-center gap-1 text-sm font-medium text-warning-fg"><Icon name="exclamation" size="sm" /> Manual override active.</p>
                    <Button v-if="orNoLocked" type="button" class="mt-1" variant="outline" size="sm" icon="pencil" @click="unlockOrNo">Edit OR Number</Button>
                    <Button v-else type="button" class="mt-1" variant="outline" size="sm" icon="refresh" @click="lockOrNo">{{ issuing ? 'Use Automatic Number' : 'Keep the Original Number' }}</Button>
                </div>
                <FormGroup id="or_date" label="OR Date" :error="form.errors.or_date" required>
                    <DatePicker id="or_date" v-model="form.or_date" :max="today" required :invalid="Boolean(form.errors.or_date)" />
                </FormGroup>
                <FormGroup id="fund_no" label="Fund" :error="form.errors.fund_no" required>
                    <Combobox id="fund_no" :model-value="form.fund_no" :options="funds.map((f) => ({ value: f.fund_no, label: f.label }))" :placeholder="issuing ? 'Choose a fund' : null" required @update:model-value="fundChanged" />
                </FormGroup>
                <TextInput id="payor" v-model="form.payor" label="Payor" required maxlength="100" :error="form.errors.payor" class="uppercase" />
                <FormGroup id="col_off" label="Collecting Officer" :error="form.errors.col_off" required>
                    <Combobox id="col_off" v-model="form.col_off" :options="officerOptions" placeholder="Search or choose a collecting officer" required :invalid="Boolean(form.errors.col_off)" empty-text="No signatory matches" />
                </FormGroup>
            </div>
        </Card>

        <Card title="Payment Mode" icon="tag">
            <div class="flex flex-wrap gap-x-6 gap-y-2">
                <Radio v-for="m in modes" :id="`pm-${m.value}`" :key="m.value" v-model="form.trans_type" name="trans_type" :value="m.value" :label="m.label" />
            </div>
            <div v-if="mode !== 1" class="mt-4 grid gap-4 md:grid-cols-3">
                <template v-if="mode === 2">
                    <FormGroup id="chk_bank" label="Drawee Bank" :error="form.errors.chk_bank" required>
                        <Combobox id="chk_bank" v-model="form.chk_bank" allow-custom :options="banks.map((b) => ({ value: b, label: b }))" placeholder="Search or type a bank" maxlength="10" required :invalid="Boolean(form.errors.chk_bank)" empty-text="New bank: keep typing" />
                    </FormGroup>
                    <TextInput id="chk_no" v-model="form.chk_no" label="Check Number" required maxlength="15" :error="form.errors.chk_no" />
                    <FormGroup id="chk_date" label="Check Date" :error="form.errors.chk_date" required><DatePicker id="chk_date" v-model="form.chk_date" required /></FormGroup>
                </template>
                <template v-else-if="mode === 3">
                    <TextInput id="mo_no" v-model="form.mo_no" label="MO Number" required maxlength="15" :error="form.errors.mo_no" />
                    <FormGroup id="mo_date" label="MO Date" :error="form.errors.mo_date" required><DatePicker id="mo_date" v-model="form.mo_date" required /></FormGroup>
                </template>
                <template v-else-if="mode === 4">
                    <TextInput id="lddap_no" v-model="form.lddap_no" label="LDDAP Number" required maxlength="30" :error="form.errors.lddap_no" />
                    <FormGroup id="lddap_date" label="LDDAP Date" :error="form.errors.lddap_date" required><DatePicker id="lddap_date" v-model="form.lddap_date" required /></FormGroup>
                </template>
                <template v-else>
                    <TextInput id="eft_source" v-model="form.eft_source" label="EFT Source" required maxlength="50" :error="form.errors.eft_source" />
                    <TextInput id="eft_ref_no" v-model="form.eft_ref_no" label="EFT Reference Number" required maxlength="50" :error="form.errors.eft_ref_no" />
                    <FormGroup id="eft_date" label="EFT Date" :error="form.errors.eft_date" required><DatePicker id="eft_date" v-model="form.eft_date" required /></FormGroup>
                </template>
            </div>
        </Card>

        <Card title="Line Items" icon="clipboard">
            <div class="space-y-3">
                <div v-for="(line, i) in form.items" :key="i" class="rounded-md border border-border bg-surface-muted p-3">
                    <div class="grid gap-3 md:grid-cols-[minmax(0,2fr)_6rem_9rem_auto]">
                        <FormGroup :id="`code-${i}`" :label="`Line ${i + 1}: Account code`">
                            <Combobox :id="`code-${i}`" :model-value="line.code" :options="codeOptions(line)" :disabled="!form.fund_no" :placeholder="form.fund_no ? 'Search or choose an account code' : 'Choose a fund first'" empty-text="No account code matches" @update:model-value="pickCode(line, $event)" />
                        </FormGroup>
                        <TextInput :id="`qty-${i}`" :model-value="line.qty" type="number" label="Copies" min="1" step="1" :disabled="catalog[line.code] && !catalog[line.code].multi" @update:model-value="setQty(line, $event)" />
                        <TextInput :id="`amt-${i}`" v-model="line.amount" type="number" label="Amount" min="0" step="0.01" required :error="form.errors[`items.${i}.amount`]" />
                        <div class="flex items-end"><Button variant="outline" icon="trash" :aria-label="`Remove line ${i + 1}`" @click="removeLine(i)" /></div>
                    </div>
                    <FormGroup :id="`desc-${i}`" label="Description" class="mt-3" :error="form.errors[`items.${i}.descript`]">
                        <Textarea :id="`desc-${i}`" v-model="line.descript" :rows="2" :maxlength="100" />
                    </FormGroup>
                    <Badge v-if="line.origin === 'system'" tone="info" class="mt-2">Added automatically with another fee</Badge>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <Button variant="outline" icon="plus" @click="addLine">Add line</Button>
                    <p class="text-sm text-text-muted">Total <span class="text-lg font-semibold text-link">{{ peso(total) }}</span></p>
                </div>
            </div>
        </Card>

        <Card v-if="takesNames" title="Participant Names" icon="users">
            <div class="space-y-2">
                <div v-for="(name, i) in form.payees" :key="i" class="flex items-end gap-2">
                    <FormGroup :id="`payee-${i}`" :label="`Participant ${i + 1}`" class="flex-1" :error="form.errors[`payees.${i}`]">
                        <Combobox :id="`payee-${i}`" v-model="form.payees[i]" allow-custom :options="payeeNames.map((n) => ({ value: n, label: n }))" placeholder="Search or type a name" :invalid="Boolean(form.errors[`payees.${i}`])" empty-text="New name: keep typing" />
                    </FormGroup>
                    <Button variant="outline" icon="trash" :aria-label="`Remove participant ${i + 1}`" @click="form.payees.splice(i, 1)" />
                </div>
                <Button variant="outline" icon="plus" @click="form.payees.push('')">Add participant</Button>
            </div>
        </Card>
    </form>
</template>
