<script setup>
import FileInput from '@cscro8/ui/Components/Forms/FileInput.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import { Head, useForm } from '@inertiajs/vue3';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** Transfer Codes & Fees: account codes and preset fees to set up another installation. */
defineProps({ counts: Object, result: { type: Object, default: null } });

const form = useForm({ csv_codes: null, confirm: '' });
const upload = () => form.post('/maintenance/data/import-codes', { forceFormData: true, onSuccess: () => form.reset() });
const n = (v) => Number(v ?? 0).toLocaleString('en-PH');
</script>

<template>
    <Head title="Transfer Codes & Fees" />

    <PageHeader title="Transfer Codes & Fees" description="Copy the account codes and preset fees to or from another installation." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Import & Export' }, { label: 'Transfer Codes & Fees' }]" />

    <Alert v-if="result && !result.ok" tone="danger" title="Nothing was changed" class="mb-6"><ul class="list-disc pl-5 text-sm"><li v-for="e in result.errors.slice(0, 50)" :key="e">{{ e }}</li></ul></Alert>
    <Alert v-else-if="result" :tone="result.errors.length ? 'warning' : 'success'" title="Merge finished" class="mb-6">
        <p class="text-sm">Account codes: {{ n(result.codesInserted) }} added, {{ n(result.codesUpdated) }} updated. Preset fees: {{ n(result.feesInserted) }} added, {{ n(result.feesUpdated) }} updated.</p>
        <ul v-if="result.errors.length" class="mt-1 list-disc pl-5 text-sm"><li v-for="e in result.errors" :key="e">{{ e }}</li></ul>
    </Alert>

    <div class="grid gap-6 lg:grid-cols-2">
        <Card title="Export" :description="`${n(counts.account_codes)} account codes and ${n(counts.preset_fees)} preset fees.`">
            <Button icon="download" href="/maintenance/data/export-codes" external>Download CSV</Button>
        </Card>
        <Card title="Import (merge)" description="Codes and fees that exist are updated, new ones are added, nothing is deleted.">
            <form class="space-y-3" @submit.prevent="upload">
                <FormGroup id="csv_codes" label="CSV file" :error="form.errors.csv_codes"><FileInput id="csv_codes" v-model="form.csv_codes" accept=".csv" :invalid="Boolean(form.errors.csv_codes)" /></FormGroup>
                <TextInput id="confirm" v-model="form.confirm" label="Type MERGE to confirm" autocomplete="off" :error="form.errors.confirm" class="max-w-xs" />
                <Button type="submit" :disabled="form.processing || !form.csv_codes || form.confirm !== 'MERGE'">Merge</Button>
            </form>
            <p class="mt-2 text-xs text-text-muted">A fund in the file must already exist here. A row that is wrong stops the whole import, and nothing changes.</p>
        </Card>
    </div>
</template>
