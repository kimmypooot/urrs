<script setup>
import FileInput from '@cscro8/ui/Components/Forms/FileInput.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import { Head, useForm } from '@inertiajs/vue3';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import SaveOfficeNotice from '@/Components/SaveOfficeNotice.vue';
import { useSaveOffice } from '@/Composables/useSaveOffice';

defineOptions({ layout: AppLayout });

const { mustChoose, withOffice } = useSaveOffice();

/** Data Sync: receipts, deposits and remarks to and from another office, as a CSV. */
defineProps({ result: { type: Object, default: null } });

const range = useForm({ date_from: '', date_to: '' });
const exportUrl = () => `/sync/export?${new URLSearchParams(Object.entries(range.data()).filter(([, v]) => v)).toString()}`;
const imp = useForm({ csv_file: null });
const upload = () => imp.transform(withOffice).post('/sync/import', { forceFormData: true, onSuccess: () => imp.reset() });
const n = (v) => Number(v ?? 0).toLocaleString('en-PH');
</script>

<template>
    <Head title="Data Sync" />

    <PageHeader title="Data Sync" description="Take receipts, deposits and remarks to another office, or add another office's." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Import & Export' }, { label: 'Data Sync' }]" />

    <Alert v-if="result" :tone="result.errors.length ? 'warning' : 'success'" title="Import finished" class="mb-6">
        <ul class="list-disc pl-5 text-sm">
            <li>{{ n(result.imported) }} receipts added; {{ n(result.skipped) }} already here, so left as they are.</li>
            <li>{{ n(result.depositsImported) }} deposits added; {{ n(result.depositsSkipped) }} already here.</li>
            <li>{{ n(result.remarksImported) }} remarks added; {{ n(result.remarksSkipped) }} already here.</li>
        </ul>
        <details v-if="result.skippedList.length" class="mt-2 text-xs"><summary class="cursor-pointer">Receipts that were already here</summary><p class="font-mono">{{ result.skippedList.join(', ') }}</p></details>
        <details v-if="result.outsideRanges.length" class="mt-2 text-xs"><summary class="cursor-pointer">{{ n(result.outsideRanges.length) }} added receipt(s) have a number outside this office's OR number ranges. Check that the file is for this office.</summary><p class="font-mono">{{ result.outsideRanges.join(', ') }}</p></details>
        <div v-if="result.errors.length" class="mt-2 text-sm"><p class="font-medium">{{ n(result.errors.length) }} item(s) could not be added<template v-if="result.errors.length > 50"> (the first 50 are shown)</template>:</p><ul class="list-disc pl-5"><li v-for="e in result.errors.slice(0, 50)" :key="e">{{ e }}</li></ul></div>
    </Alert>

    <div class="grid gap-6 lg:grid-cols-2">
        <Card title="Export" description="Everything issued or deposited in the dates you choose.">
            <form class="flex flex-wrap items-end gap-3" @submit.prevent>
                <div><label for="df" class="block text-sm font-medium">From</label><input id="df" v-model="range.date_from" type="date" class="rounded border border-border px-2 py-1 text-sm" /></div>
                <div><label for="dt" class="block text-sm font-medium">To</label><input id="dt" v-model="range.date_to" type="date" class="rounded border border-border px-2 py-1 text-sm" /></div>
                <Button icon="download" :href="exportUrl()" external>Download CSV</Button>
            </form>
            <p class="mt-2 text-xs text-text-muted">Leave the dates empty to export everything. Cancelled receipts are included; deleted ones are not.</p>
        </Card>
        <Card title="Import" description="Add the receipts, deposits and remarks in another office's file.">
            <SaveOfficeNotice />
            <form class="space-y-3" @submit.prevent="upload">
                <FormGroup id="csv_file" label="CSV file" :error="imp.errors.csv_file"><FileInput id="csv_file" v-model="imp.csv_file" accept=".csv" :invalid="Boolean(imp.errors.csv_file)" /></FormGroup>
                <Button type="submit" icon="upload" :disabled="imp.processing || !imp.csv_file || mustChoose">{{ imp.processing ? 'Importing…' : 'Import' }}</Button>
            </form>
            <p class="mt-2 text-xs text-text-muted">It only adds: an OR number or deposit already here is skipped, never changed. A receipt that cannot be right (a date after today, lines that do not add up to its total) is refused and listed. Make a backup first if the file is large.</p>
        </Card>
    </div>
</template>
