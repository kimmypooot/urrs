<script setup>
import { computed } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** Legacy System Export: receipts as ORREC.DBF and ORDET.DBF for the legacy receipt system. */
const props = defineProps({
    from: String, to: String, cutoff: { type: String, default: null }, error: { type: String, default: null },
    summary: { type: Object, default: null }, history: { type: Array, required: true }, zipOk: Boolean, keepDays: Number, showOffice: Boolean,
});

const period = useForm({ from: props.from, to: props.to });
const preview = () => router.get('/maintenance/legacy-export', { from: period.from, to: period.to }, { preserveScroll: true });

const form = useForm({ from: props.from, to: props.to, fingerprint: props.summary?.fingerprint ?? '', confirm_reviewed: false, confirm_shortened: false, confirm_reexport: false });
const acc = computed(() => props.summary?.truncations_acceptable ?? []);
const needsReexport = computed(() => props.summary && !props.summary.prior.first_export);
const ready = computed(() => form.confirm_reviewed && (!acc.value.length || form.confirm_shortened) && (!needsReexport.value || form.confirm_reexport));
const generate = () => {
    form.from = props.summary.from;
    form.to = props.summary.to;
    form.fingerprint = props.summary.fingerprint;
    form.post('/maintenance/legacy-export/generate');
};

const money = (n) => Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const num = (n) => Number(n).toLocaleString('en-PH');
const status = { generated: ['info', 'Ready to download'], downloaded: ['success', 'Downloaded'], success: ['success', 'Downloaded'], failed: ['danger', 'Failed'], generating: ['neutral', 'Incomplete'] };
const labels = { ORNO: 'OR number', FUND_NO: 'Fund number', CODE: 'Account code', AGENCY: 'Agency', PAYOR: 'Payor', FUNDDESC: 'Fund description', CHKBANK: 'Bank / payment source', CHKNO: 'Check / reference number', MONO: 'Money order number', COLOFF: 'Collecting officer', NATURE: 'Account description', DESCRIPT: 'Description' };
</script>

<template>
    <Head title="Legacy System Export" />

    <PageHeader title="Legacy System Export" description="Issued receipts as ORREC.DBF and ORDET.DBF, to add to the legacy receipt system." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Import & Export' }, { label: 'Legacy System Export' }]" />

    <Alert tone="danger" title="Important" class="mb-4">
        Never edit, rename or partly replace the generated DBF files, and never copy them over the legacy system's own files: add them with the import program that comes in the package (APPEND.PRG). Back up the legacy database first, and close the legacy system on every workstation while it is updated. URRS never changes the legacy database, and generating files never changes a receipt.
    </Alert>

    <Alert v-if="error" tone="danger" class="mb-4">{{ error }}</Alert>
    <Alert v-if="!zipOk" tone="warning" class="mb-4">PHP's zip extension is off, so packages cannot be made. Turn on <code>extension=zip</code> in php.ini.</Alert>

    <Card title="1. Choose the coverage period" class="mb-6">
        <form class="flex flex-wrap items-end gap-4" @submit.prevent="preview">
            <div><label class="mb-1 block text-sm font-medium" for="from">From</label><DatePicker id="from" v-model="period.from" /></div>
            <div><label class="mb-1 block text-sm font-medium" for="to">To</label><DatePicker id="to" v-model="period.to" /></div>
            <Button type="submit" icon="search">Preview export</Button>
        </form>
        <p v-if="cutoff" class="mt-3 text-sm text-text-muted">Receipts dated on or before <strong>{{ cutoff }}</strong> are already in the legacy system and cannot be exported (the Legacy Cutoff Date in System Settings). Previewing makes no files.</p>
        <Alert v-else tone="warning" class="mt-3">The Legacy Cutoff Date is not set, so nothing can be exported. An administrator sets it in <Link href="/settings" class="underline">System Settings</Link>.</Alert>
    </Card>

    <template v-if="summary">
        <Card title="2. Preview and reconciliation" class="mb-6">
            <dl class="mb-4 grid gap-4 sm:grid-cols-4">
                <div><dt class="text-xs uppercase text-text-muted">Coverage</dt><dd class="font-medium">{{ summary.from }} to {{ summary.to }}</dd></div>
                <div><dt class="text-xs uppercase text-text-muted">OR records</dt><dd class="text-xl font-semibold">{{ num(summary.orrec_count) }}</dd></div>
                <div><dt class="text-xs uppercase text-text-muted">OR detail records</dt><dd class="text-xl font-semibold">{{ num(summary.ordet_count) }}</dd></div>
                <div><dt class="text-xs uppercase text-text-muted">Total collection</dt><dd class="text-xl font-semibold">₱{{ money(summary.total) }}</dd></div>
            </dl>
            <table class="w-full text-sm">
                <thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">Check</th><th class="p-2 text-right">URRS</th><th class="p-2 text-right">Export</th><th class="p-2 text-center">Status</th></tr></thead>
                <tbody>
                    <tr v-for="r in summary.reconciliation.rows" :key="r.label" class="border-b border-border/50" :class="r.match ? '' : 'bg-danger-bg'">
                        <td class="p-2">{{ r.label }}</td>
                        <td class="p-2 text-right tabular-nums">{{ r.money ? money(r.urrs) : num(r.urrs) }}</td>
                        <td class="p-2 text-right tabular-nums">{{ r.money ? money(r.export) : num(r.export) }}</td>
                        <td class="p-2 text-center"><Badge :tone="r.match ? 'success' : 'danger'">{{ r.match ? 'Match' : 'Different' }}</Badge></td>
                    </tr>
                </tbody>
            </table>
            <p v-if="!summary.reconciliation.passed" class="mt-2 text-sm text-danger-fg">The figures do not match, so the files cannot be made. Contact the system administrator.</p>
        </Card>

        <Card title="3. Problems to check" class="mb-6">
            <Alert v-if="!summary.validation.errors.length && !acc.length && summary.prior.first_export && summary.reconciliation.passed" tone="success">No problems found. The figures match and none of these receipts was exported before.</Alert>
            <Alert v-if="summary.validation.errors.length" tone="danger" title="Do not continue. Correct these in URRS, then preview again:" class="mb-3">
                <ul class="list-disc pl-5"><li v-for="e in summary.validation.errors" :key="e">{{ e }}</li></ul>
            </Alert>
            <div v-if="acc.length" class="mb-4">
                <p class="mb-1 font-medium text-warning-fg">{{ acc.length }} value{{ acc.length === 1 ? '' : 's' }} will be shortened</p>
                <p class="mb-2 text-sm text-text-muted">The legacy fields are smaller than URRS's. If a shortened value loses something important, edit that receipt and preview again. Otherwise accept them in step 4.</p>
                <div class="overflow-x-auto"><table class="w-full text-xs">
                    <thead><tr class="border-b border-border text-left uppercase text-text-muted"><th class="p-1">OR No.</th><th class="p-1">Field</th><th class="p-1 text-right">Fits</th><th class="p-1">In URRS</th><th class="p-1">In the legacy file</th><th class="p-1 text-right">Lost</th></tr></thead>
                    <tbody><tr v-for="(t, i) in acc" :key="i" class="border-b border-border/50"><td class="p-1 font-mono">{{ t.or_no }}</td><td class="p-1">{{ labels[t.field] ?? t.field }}</td><td class="p-1 text-right">{{ t.width }}</td><td class="p-1">{{ t.original }}</td><td class="p-1">{{ t.stored }}</td><td class="p-1 text-right">{{ t.lost }}</td></tr></tbody>
                </table></div>
            </div>
            <Alert v-if="!summary.prior.first_export" tone="warning" title="Some of this was exported before">
                <ul class="list-disc pl-5 text-sm">
                    <li v-for="p in summary.prior.same_period" :key="p.export_code">Same period: {{ p.export_code }}, {{ p.exported_at }} by {{ p.exported_by }}</li>
                    <li v-for="p in summary.prior.overlapping" :key="p.export_code">Overlaps {{ p.export_code }} ({{ p.period_from }} to {{ p.period_to }}), {{ p.exported_at }} by {{ p.exported_by }}</li>
                    <li v-if="summary.prior.previously_exported.length">{{ num(summary.prior.previously_exported.length) }} receipt(s) were in an earlier export: <span class="font-mono">{{ summary.prior.previously_exported.slice(0, 30).join(', ') }}<span v-if="summary.prior.previously_exported.length > 30"> …</span></span></li>
                </ul>
                <p class="mt-1 text-sm">If an earlier package was already imported, the legacy import program refuses this one and adds nothing, so no receipt can be added twice.</p>
            </Alert>
        </Card>

        <Card title="4. Generate the files" class="mb-6">
            <p v-if="!summary.exportable" class="text-sm text-text-muted">The files cannot be generated until the problems in step 3 are corrected and the figures in step 2 match.</p>
            <form v-else class="space-y-3" @submit.prevent="generate">
                <p class="text-sm">URRS will make <code>ORREC.DBF</code> and <code>ORDET.DBF</code> for <strong>{{ num(summary.orrec_count) }}</strong> receipts totalling <strong>₱{{ money(summary.total) }}</strong>, check both, then offer the download.</p>
                <Checkbox id="c1" v-model="form.confirm_reviewed" label="I have reviewed the preview and the reconciliation above." />
                <Checkbox v-if="acc.length" id="c2" v-model="form.confirm_shortened" :label="`I accept the ${acc.length} shortened value${acc.length === 1 ? '' : 's'} listed in step 3.`" />
                <Checkbox v-if="needsReexport" id="c3" v-model="form.confirm_reexport" label="Some of this was exported before, and I want a new export package." />
                <Button type="submit" icon="download" :disabled="!ready || form.processing || !zipOk">{{ form.processing ? 'Generating…' : 'Generate legacy DBF files' }}</Button>
            </form>
        </Card>
    </template>

    <Card title="Recent exports">
        <div class="overflow-x-auto"><table class="w-full text-sm">
            <thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">Export ID</th><th v-if="showOffice" class="p-2">Office</th><th class="p-2">Period</th><th class="p-2 text-right">ORs</th><th class="p-2 text-right">Total</th><th class="p-2">By</th><th class="p-2">Status</th><th class="p-2"></th></tr></thead>
            <tbody>
                <tr v-for="h in history" :key="h.id" class="border-b border-border/50">
                    <td class="p-2 font-mono">{{ h.export_code }}</td><td v-if="showOffice" class="p-2">{{ h.office_name ?? 'Not tied to one office' }}</td><td class="p-2">{{ h.period_from }} to {{ h.period_to }}</td>
                    <td class="p-2 text-right">{{ num(h.orrec_count) }}</td><td class="p-2 text-right tabular-nums">{{ money(h.total_amount) }}</td>
                    <td class="p-2">{{ h.exported_by }}<span class="block text-xs text-text-muted">{{ h.exported_at }}</span></td>
                    <td class="p-2"><Badge :tone="(status[h.status] ?? ['neutral'])[0]">{{ (status[h.status] ?? [null, h.status])[1] }}</Badge></td>
                    <td class="p-2 text-right"><Link v-if="['generated', 'downloaded'].includes(h.status)" :href="`/maintenance/legacy-export/result/${h.export_code}`" class="text-primary underline">Open</Link></td>
                </tr>
                <tr v-if="!history.length"><td :colspan="showOffice ? 8 : 7" class="p-4 text-center text-text-muted">No exports yet.</td></tr>
            </tbody>
        </table></div>
        <p class="mt-2 text-xs text-text-muted">Packages are kept on the server for {{ keepDays }} days; the history is kept for good.</p>
    </Card>
</template>
