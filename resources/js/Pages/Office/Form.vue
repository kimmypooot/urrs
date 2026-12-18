<script setup>
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import CheckboxGroup from '@cscro8/ui/Components/Forms/CheckboxGroup.vue';
import Radio from '@cscro8/ui/Components/Forms/Radio.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import Switch from '@cscro8/ui/Components/Forms/Switch.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** Add or edit an office: its details, its IMIS unit code, and which funds it may use for new receipts. */
const props = defineProps({
    office: { type: Object, default: null },
    values: { type: Object, required: true },
    funds: { type: Array, required: true },
    userCount: { type: Number, default: 0 },
});

const form = useForm({ ...props.values });
const fundOptions = computed(() => props.funds.map((f) => ({ value: f.fund_no, label: `${f.fund_no} — ${f.fund_desc}` })));
const defaultOptions = computed(() => [
    { value: '-', label: 'No default (personnel choose the fund)' },
    ...props.funds.filter((f) => form.funds.includes(f.fund_no)).map((f) => ({ value: f.fund_no, label: `${f.fund_no} — ${f.fund_desc}` })),
]);
const changeFunds = (list) => {
    form.funds = list;
    if (form.default_fund !== '-' && !list.includes(form.default_fund)) form.default_fund = '-';
};

const submit = () => (props.office ? form.put(`/office/${props.office.id}`) : form.post('/office'));
const back = props.office ? `/office/${props.office.id}` : '/office';
</script>

<template>
    <Head :title="office ? 'Edit Office' : 'Add Office'" />

    <PageHeader :title="office ? `Edit ${office.office_name}` : 'Add Office'" :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Office Management', href: '/office' }, { label: office ? 'Edit' : 'Add' }]" />

    <form class="mx-auto max-w-3xl space-y-6" @submit.prevent="submit">
        <Card title="Office">
            <div class="space-y-4">
                <TextInput id="office_name" v-model="form.office_name" label="Office name" required maxlength="200" :error="form.errors.office_name" />
                <TextInput id="imis_code" v-model="form.imis_code" label="IMIS unit code" maxlength="20" :disabled="Boolean(office?.imis_code)" :required="!office" :helper-text="office?.imis_code ? 'Links this office to IMIS, so it cannot be changed.' : 'The code of this office\'s unit in IMIS. People whose IMIS unit has this code are placed in this office.'" :error="form.errors.imis_code" />
                <div>
                    <label for="office_address" class="block text-sm font-medium text-text">Office address <span class="text-danger">*</span></label>
                    <Textarea id="office_address" v-model="form.office_address" class="mt-1" :rows="2" maxlength="500" :invalid="Boolean(form.errors.office_address)" required />
                    <p v-if="form.errors.office_address" class="mt-1 text-sm text-danger-fg">{{ form.errors.office_address }}</p>
                </div>
                <TextInput id="contact_details" v-model="form.contact_details" label="Contact details" required maxlength="255" helper-text="Or N/A if there are none." :error="form.errors.contact_details" />
                <div>
                    <label for="status" class="block text-sm font-medium text-text">Status</label>
                    <Select id="status" v-model="form.status" class="mt-1" :options="[{ value: 'active', label: 'Active' }, { value: 'inactive', label: 'Inactive' }]" />
                    <p class="mt-1 text-xs text-text-muted">An inactive office cannot issue new receipts.</p>
                    <p v-if="form.errors.status" class="mt-1 text-sm text-danger-fg">{{ form.errors.status }}</p>
                </div>
                <div>
                    <Switch id="is_test" v-model="form.is_test" label="Test office" />
                    <p class="mt-1 text-xs text-text-muted">For reproducing problems. Its receipts are marked TEST and left out of the all-offices lists and reports; an administrator can issue under it without using a real office's numbers.</p>
                </div>
            </div>
        </Card>

        <Card title="Funds for new receipts" description="Receipts already issued are never checked against this.">
            <div class="space-y-4">
                <div class="space-y-2" role="radiogroup" aria-label="Funds this office may use">
                    <Radio id="mode-all" v-model="form.fund_mode" value="all" name="fund_mode" label="Every fund" />
                    <Radio id="mode-selected" v-model="form.fund_mode" value="selected" name="fund_mode" label="Only the funds selected below" />
                    <p v-if="form.errors.fund_mode" class="text-sm text-danger-fg">{{ form.errors.fund_mode }}</p>
                </div>
                <template v-if="form.fund_mode === 'selected'">
                    <CheckboxGroup id="funds" legend="Active funds" :model-value="form.funds" :options="fundOptions" :error="form.errors.funds" @update:model-value="changeFunds" />
                    <div>
                        <label for="default_fund" class="block text-sm font-medium text-text">Default fund</label>
                        <Select id="default_fund" v-model="form.default_fund" class="mt-1" :options="defaultOptions" />
                        <p v-if="form.errors.default_fund" class="mt-1 text-sm text-danger-fg">{{ form.errors.default_fund }}</p>
                    </div>
                    <Alert v-if="!form.funds.length" tone="warning">With no fund selected, this office cannot issue new receipts.</Alert>
                </template>
            </div>
        </Card>

        <div class="flex justify-end gap-2">
            <Button variant="outline" :href="back">Cancel</Button>
            <Button type="submit" :disabled="form.processing">{{ office ? 'Save changes' : 'Add office' }}</Button>
        </div>
    </form>
</template>
