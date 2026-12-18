<script setup>
import FileInput from '@cscro8/ui/Components/Forms/FileInput.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import { useAuthorization } from '@/Composables/useAuthorization';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** Legacy Data Import: upload the old OR system's data, and the history of every batch. */
const props = defineProps({
    ready: Boolean, rbReady: Boolean, filters: Object, page: Number, pages: Number, total: Number, batches: Array, users: Array,
    audit: Array, apage: Number, apages: Number, job: Object, maxUpload: String, cutoff: String, zipOk: Boolean,
    statusLabels: Object, rollbackLabels: Object, auditLabels: Object,
});
const { can } = useAuthorization();

const up = useForm({ source: null });
const upload = () => up.post('/maintenance/legacy-import/upload', { forceFormData: true });

const f = useForm({ ...props.filters });
const filter = () => router.get('/maintenance/legacy-import', Object.fromEntries(Object.entries(f.data()).filter(([, v]) => v !== '' && v !== null)), { preserveScroll: true });
const go = (q) => router.get('/maintenance/legacy-import', { ...Object.fromEntries(Object.entries(props.filters).filter(([, v]) => v !== '')), ...q }, { preserveScroll: true });

const tone = (s) => ({ completed: 'success', failed: 'danger', refused: 'danger', staged: 'warning', undone: 'neutral', cancelled: 'neutral', partially_undone: 'warning' })[s] ?? 'info';
const num = (n) => (n === null || n === undefined ? '—' : Number(n).toLocaleString('en-PH'));
</script>

<template>
    <Head title="Legacy Data Import" />

    <PageHeader title="Legacy Data Import" description="Bring receipts from the old OR system into URRS as read-only history." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Import & Export' }, { label: 'Legacy Data Import' }]">
        <template #actions><Button v-if="can('legacy.undo-all') && rbReady" variant="outline" href="/maintenance/legacy-import/undo-all">Undo all imports</Button></template>
    </PageHeader>

    <Alert v-if="!ready" tone="warning" class="mb-4">Legacy Data Import is not installed on this database.</Alert>
    <Alert v-if="job" tone="warning" class="mb-4">An Undo All is in progress. <Link :href="`/maintenance/legacy-import/undo-all/${job.id}`" class="underline">Open it</Link>.</Alert>
    <Alert v-if="!cutoff" tone="warning" class="mb-4">The Legacy Cutoff Date is not set, so nothing can be validated. An administrator sets it in <Link href="/settings" class="underline">System Settings</Link>.</Alert>

    <Card v-if="can('legacy.import') && ready" title="Start an import" description="Upload a ZIP of the legacy data folder (it must hold orrec.dbf and ordet.dbf)." class="mb-6">
        <Alert tone="info" class="mb-3">Nothing is added to URRS until you confirm at the last step, after a preview. Imported receipts are read-only history: they cannot be printed, edited, cancelled or deleted, and the whole import can be undone. Maximum upload: {{ maxUpload }}.</Alert>
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="upload">
            <FormGroup id="source" label="ZIP file" :error="up.errors.source" class="w-full max-w-md"><FileInput id="source" v-model="up.source" accept=".zip" :invalid="Boolean(up.errors.source)" /></FormGroup>
            <Button type="submit" icon="upload" :disabled="up.processing || !up.source || !zipOk">{{ up.processing ? 'Uploading…' : 'Upload' }}</Button>
        </form>
    </Card>

    <Card title="Imports" class="mb-6">
        <form class="mb-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-6" @submit.prevent="filter">
            <div><label class="block text-xs">From</label><input v-model="f.from" type="date" class="w-full rounded border border-border px-2 py-1 text-sm" /></div>
            <div><label class="block text-xs">To</label><input v-model="f.to" type="date" class="w-full rounded border border-border px-2 py-1 text-sm" /></div>
            <div><label class="block text-xs">By</label><Select v-model="f.user"><option value="">Anyone</option><option v-for="u in users" :key="u" :value="u">{{ u }}</option></Select></div>
            <div><label class="block text-xs">Status</label><Select v-model="f.status"><option value="">Any</option><option v-for="(l, k) in statusLabels" :key="k" :value="k">{{ l }}</option></Select></div>
            <div><TextInput v-model="f.file" label="File" /></div>
            <div class="flex items-end"><Button type="submit" variant="outline">Filter</Button></div>
        </form>
        <div class="overflow-x-auto"><table class="w-full text-sm">
            <thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">Batch</th><th class="p-2">File</th><th class="p-2">By</th><th class="p-2">Status</th><th class="p-2 text-right">Imported</th><th class="p-2 text-right">Lines</th><th class="p-2 text-right">Skipped</th><th class="p-2">Undo</th></tr></thead>
            <tbody>
                <tr v-for="b in batches" :key="b.id" class="border-b border-border/50">
                    <td class="p-2"><Link :href="`/maintenance/legacy-import/${b.id}`" class="font-mono text-primary underline">{{ b.batch_code }}</Link><span class="block text-xs text-text-muted">{{ b.created_at }}</span></td>
                    <td class="p-2">{{ b.source_name }}</td><td class="p-2">{{ b.created_by }}</td>
                    <td class="p-2"><Badge :tone="tone(b.status)">{{ statusLabels[b.status] ?? b.status }}</Badge><span v-if="b.error_message" class="block max-w-xs text-xs text-danger-fg">{{ b.error_message }}</span></td>
                    <td class="p-2 text-right tabular-nums">{{ num(b.n_imported) }}</td><td class="p-2 text-right tabular-nums">{{ num(b.n_imported_lines) }}</td><td class="p-2 text-right tabular-nums">{{ num(b.n_skipped) }}</td>
                    <td class="p-2 text-xs">{{ b.rollback_status && b.rollback_status !== 'none' ? rollbackLabels[b.rollback_status] : '' }}</td>
                </tr>
                <tr v-if="!batches.length"><td colspan="8" class="p-4 text-center text-text-muted">No imports yet.</td></tr>
            </tbody>
        </table></div>
        <div v-if="pages > 1" class="mt-3 flex items-center justify-center gap-3 text-sm">
            <Button variant="outline" :disabled="page <= 1" @click="go({ page: page - 1 })">Previous</Button><span>Page {{ page }} of {{ pages }} ({{ num(total) }})</span><Button variant="outline" :disabled="page >= pages" @click="go({ page: page + 1 })">Next</Button>
        </div>
    </Card>

    <Card title="Audit trail">
        <div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">When</th><th class="p-2">Who</th><th class="p-2">What</th><th class="p-2">Batch</th></tr></thead>
            <tbody><tr v-for="a in audit" :key="a.id" class="border-b border-border/50"><td class="p-2 whitespace-nowrap">{{ a.created_at }}</td><td class="p-2">{{ a.username }}</td><td class="p-2">{{ auditLabels[a.event_type] ?? a.event_type }}</td><td class="p-2 font-mono text-xs">{{ a.record_key }}</td></tr>
            <tr v-if="!audit.length"><td colspan="4" class="p-4 text-center text-text-muted">Nothing yet.</td></tr></tbody></table></div>
        <div v-if="apages > 1" class="mt-3 flex items-center justify-center gap-3 text-sm"><Button variant="outline" :disabled="apage <= 1" @click="go({ apage: apage - 1 })">Previous</Button><span>Page {{ apage }} of {{ apages }}</span><Button variant="outline" :disabled="apage >= apages" @click="go({ apage: apage + 1 })">Next</Button></div>
    </Card>
</template>
