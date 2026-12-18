<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import { useAuthorization } from '@/Composables/useAuthorization';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** One import batch, from upload to reconciliation. The step the batch is on decides what shows. */
const props = defineProps({
    b: Object, rows: Array, count: Number, page: Number, pages: Number, category: String, reason: String, decision: String,
    rrows: Array, rcount: Number, rpage: Number, rpages: Number, groups: [Object, Array], review: Object, backup: Object, canBackup: Boolean, cutoff: String,
    funds: Object, samples: Array, attempts: Array, rbReady: Boolean, undoEligibility: Array, trail: Array, startDefault: String,
    reasons: Object, guide: Object, notes: Object, unclassified: String, suggestions: Object, auditLabels: Object, rollbackLabels: Object, statusLabels: Object, fundSkip: String, backupHours: Number,
});
const { can } = useAuthorization();
const base = `/maintenance/legacy-import/${props.b.id}`;
const st = props.b.status;
const sum = props.b.summary ?? {};
const sf = props.b.source_files ?? {};
const money = (v) => Number(v ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const num = (v) => Number(v ?? 0).toLocaleString('en-PH');

const steps = ['Upload', 'Choose folder', 'Check mapping', 'Validate', 'Decide and confirm', 'Import', 'Reconcile'];
const now = { uploaded: 2, inspected: 3, mapped: 4, staged: 5, importing: 6, completed: 7, failed: 4, undoing: 7, partially_undone: 7 }[st] ?? 0;
const cancellable = ['uploaded', 'inspected', 'mapped', 'staged', 'failed'].includes(st);

const post = (path, data = {}, opts = {}) => router.post(`${base}${path}`, data, { preserveScroll: true, ...opts });
const cancel = async () => {
    if (await confirm({ title: 'Cancel this import', text: `Cancel batch ${props.b.batch_code}? Its uploaded files are deleted. Nothing has been imported, so no receipt changes.`, tone: 'danger', confirmText: 'Cancel the batch' })) post('/cancel');
};

// 2. folder
const folder = ref(props.b.source_folder ?? '');
const folders = computed(() => Object.entries(sf.toc?.folders ?? {}));
const folderNote = (dir, f) => (f.urrs_export ? 'URRS export package (URRS receipts sent to the legacy system): cannot be imported' : Number(f.orrec_records) === 0 ? 'Empty (a blank template)' : /backup|test|bkup|tmp|old/i.test(dir) ? 'The name suggests a backup or test copy' : '');

// 3. mapping
const legacyFunds = computed(() => Object.entries(sf.funds ?? {}));
const norm = (v) => String(v ?? '').replace(/\s+/g, ' ').trim().toUpperCase();
const saved = props.b.mapping?.funds ?? null;
const pick = reactive({});
for (const [lf, info] of Object.entries(sf.funds ?? {})) {
    pick[lf] = saved !== null ? (lf in saved ? (saved[lf] === null ? props.fundSkip : String(saved[lf])) : '') : props.funds[lf] !== undefined && norm(props.funds[lf]) === norm(info.desc) ? lf : '';
}
const fundStatus = (lf, info) => {
    const p = pick[lf];
    const rc = `${num(info.count)} receipt${Number(info.count) === 1 ? '' : 's'}`;
    if (!p) return ['danger', 'Choose a URRS fund, or "Do not import"'];
    if (p === props.fundSkip) return ['neutral', `Its ${rc} will not be imported (rejected)`];
    if (p === lf && norm(props.funds[p]) === norm(info.desc)) return ['success', 'Same number and name as in the old system'];
    if (p === lf) return ['warning', 'Same number, different name: make sure it is the right fund'];
    return ['warning', 'Different number from the old system: make sure it is the right fund'];
};
const openFunds = computed(() => legacyFunds.value.filter(([lf]) => !pick[lf]).length);
const mapOk = ref(false);
const saveMapping = () => post('/mapping', { fund: { ...pick }, confirm: mapOk.value ? 1 : 0 });

// 4. validate
const startDate = ref(sum.start_date ?? props.startDefault);
const changed = computed(() => !!sum.start_date && startDate.value !== sum.start_date);
const validating = ref(false);
const validate = () => post('/validate', { start_date: startDate.value }, { onStart: () => (validating.value = true), onFinish: () => (validating.value = false) });

// 5. decisions
const picked = ref([]);
const allPicked = computed({
    get: () => props.rrows.length > 0 && picked.value.length === props.rrows.length,
    set: (v) => (picked.value = v ? props.rrows.map((r) => r.id) : []),
});
watch(() => props.rrows, () => (picked.value = []));
const decide = (d, ids, reason = null) => post('/decide', { decision: d, ids, reason });
const one = (d, id) => post('/decide', { one: `${d}:${id}` });
const bulkReason = async (rc, d) => {
    const word = d === 'import' ? 'Import' : 'Skip';
    if (await confirm({ title: `${word} all of these`, text: `Mark all under "${props.guide[rc]?.[0] ?? rc}" as ${word}? You can still change single receipts afterwards.`, confirmText: `Mark all ${word}` })) decide(d, [], rc);
};
const visit = (q) => router.get(base, { decision: props.decision, ...(props.reason ? { reason: props.reason } : {}), ...q }, { preserveScroll: true, preserveState: true });
const browse = (q) => router.get(base, { category: props.category || undefined, reason: st === 'staged' ? undefined : props.reason || undefined, ...q }, { preserveScroll: true });

const nRev = sum.categories?.review ?? 0;
const undec = props.review?.undecided?.[0] ?? 0;
const decided = nRev - undec;
const pct = nRev > 0 ? Math.floor((decided * 100) / nRev) : 100;
const toImport = (sum.categories?.eligible ?? 0) + (props.review?.import?.[0] ?? 0);
const toTotal = Number(sum.eligible_total ?? 0) + Number(props.review?.import?.[1] ?? 0);
const blockers = computed(() => {
    const l = [];
    if (!sum.start_date) l.push('This batch was validated before the Import Starting Date existed. Choose the date and validate again.');
    else if (toImport === 0) l.push('There is no receipt to import from this starting date. Choose another date and validate again.');
    if (undec > 0) l.push(`${num(undec)} receipt(s) still need your decision (Import or Skip).`);
    if (props.backup && !props.backup.ok) l.push(props.backup.message);
    if (changed.value) l.push('The Import Starting Date was changed above but not validated. These figures are for the date last validated.');
    return l;
});
const importOk = ref(false);
const importNow = async () => {
    if (await confirm({ title: 'Import legacy receipts', text: `Import ${num(toImport)} receipts (₱${money(toTotal)}) into URRS now? They can be removed again only with Undo import.`, confirmText: 'Import now' })) post('/import', { confirm: 1, start_date: startDate.value });
};
const backupNow = () => router.post('/backup/automated/run', {}, { preserveScroll: true });

const catTabs = computed(() => (st === 'staged' ? { eligible: 'Imported with no problems', excluded: 'Excluded', rejected: 'Rejected' } : { review: 'To review', eligible: 'Eligible', excluded: 'Excluded', rejected: 'Rejected', '': 'All' }));
const tone = (c) => ({ eligible: 'success', review: 'warning', excluded: 'neutral', rejected: 'danger' })[c] ?? 'neutral';
const outcomeLabel = { imported: 'Imported', removed: 'Removed by undo', skipped: 'Skipped' };
const reasonLabel = (rc) => props.guide[rc]?.[0] ?? props.reasons[rc]?.[1] ?? rc;
const reviewReasons = (r) => r.reasons.split(',').filter((x) => props.reasons[x]?.[0] === 'review');
const rbs = props.b.rollback_status ?? 'none';
const res = sum.result;
const undoStates = ['completed', 'partially_undone', 'undoing', 'undone'];
</script>

<template>
    <Head :title="`Import ${b.batch_code}`" />

    <PageHeader :title="`Import ${b.batch_code}`" :description="`${b.source_name} · uploaded by ${b.created_by}, ${b.created_at}`" :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Legacy Data Import', href: '/maintenance/legacy-import' }, { label: b.batch_code }]">
        <template #actions><Button v-if="cancellable && can('legacy.import')" variant="outline" @click="cancel">Cancel batch</Button></template>
    </PageHeader>

    <ol v-if="now > 0" class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="Import steps">
        <li v-for="(l, i) in steps" :key="l" class="rounded-full border px-3 py-1" :class="i + 1 < now ? 'border-success text-text' : i + 1 === now ? 'border-primary bg-primary font-semibold text-white' : 'border-border text-text-muted'" :aria-current="i + 1 === now ? 'step' : undefined">{{ i + 1 < now ? '✓' : i + 1 }} {{ l }}</li>
    </ol>
    <Alert v-else-if="st === 'refused'" tone="danger" class="mb-4"><strong>This upload was refused.</strong> {{ b.error_message }} Upload a new file from the Legacy Data Import page.</Alert>
    <Alert v-else tone="info" class="mb-4">This batch was <strong>{{ st === 'undone' ? 'undone' : 'cancelled' }}</strong><span v-if="st === 'undone'"> by {{ b.undone_by }}, {{ b.undone_at }}: its receipts were removed from URRS again</span>.</Alert>
    <Alert v-if="st === 'partially_undone'" tone="warning" class="mb-4"><strong>Partly undone.</strong> {{ b.rollback_summary }} <a href="#undo" class="underline">See the undo section</a>.</Alert>
    <Alert v-if="st === 'failed' && b.error_message" tone="danger" class="mb-4"><strong>The import failed and was rolled back.</strong> {{ b.error_message }} Validate the batch again to retry.</Alert>

    <!-- 2. folder -->
    <Card v-if="['uploaded', 'inspected', 'mapped'].includes(st) && folders.length" id="folder" title="Choose the folder with the legacy data" class="mb-6">
        <p class="mb-2 text-sm text-text-muted">Folders in the archive that hold <code>orrec.dbf</code> and <code>ordet.dbf</code>. Choose the office's live data, not a backup, test or blank copy. Nothing is combined across folders.</p>
        <form @submit.prevent="post('/folder', { folder })">
            <table class="mb-3 w-full text-sm">
                <thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2"></th><th class="p-2">Folder</th><th class="p-2 text-right">Receipt headers</th><th class="p-2 text-right">Detail rows</th><th class="p-2">Archived (orrec.zip)</th><th class="p-2">Updated</th><th class="p-2"></th></tr></thead>
                <tbody>
                    <tr v-for="[dir, f] in folders" :key="dir" class="border-b border-border/50" :class="f.urrs_export ? 'text-text-muted' : ''">
                        <td class="p-2"><input v-model="folder" type="radio" :value="dir" :disabled="!!f.urrs_export" :aria-label="`Folder ${dir}`" /></td>
                        <td class="p-2 font-mono">{{ dir }}</td>
                        <td class="p-2 text-right">{{ f.orrec_records === null ? '?' : num(f.orrec_records) }}</td>
                        <td class="p-2 text-right">{{ f.ordet_records === null ? '?' : num(f.ordet_records) }}</td>
                        <td class="p-2">{{ f.orrec_zip !== null ? 'Yes' : 'No' }}</td>
                        <td class="p-2">{{ f.orrec_updated }}</td>
                        <td class="p-2 text-xs text-warning-fg">{{ folderNote(dir, f) }}</td>
                    </tr>
                </tbody>
            </table>
            <Button type="submit" :disabled="!folder">{{ st === 'uploaded' ? 'Read this folder' : 'Read the chosen folder again' }}</Button>
            <span v-if="st !== 'uploaded'" class="ml-2 text-xs text-text-muted">Reading another folder discards the mapping.</span>
        </form>
    </Card>

    <!-- source tables -->
    <Card v-if="sf.tables" :title="`Source tables (${b.source_folder})`" class="mb-6">
        <table class="w-full text-sm">
            <thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">Table</th><th class="p-2 text-right">Records</th><th class="p-2 text-right">Deleted</th><th class="p-2 text-right">Active</th><th class="p-2">Dates</th><th class="p-2">Notes</th></tr></thead>
            <tbody>
                <template v-for="[role, label] in [['current', 'Receipt headers (orrec.dbf)'], ['archive', 'Archived receipt headers (orrec.zip)'], ['details', 'Detail lines (ordet.dbf)']]" :key="role">
                    <tr v-if="sf.tables[role]" class="border-b border-border/50 align-top">
                        <td class="p-2"><strong>{{ label }}</strong><span class="block font-mono text-xs text-text-muted">{{ sf.tables[role].entry }} · SHA-256 {{ sf.tables[role].sha256.slice(0, 12) }}…</span></td>
                        <td class="p-2 text-right">{{ num(sf.tables[role].info.complete) }}<span v-if="sf.tables[role].info.truncated" class="block text-xs text-danger-fg">of {{ num(sf.tables[role].info.declared) }} declared</span></td>
                        <td class="p-2 text-right">{{ num(sf.tables[role].stats.deleted) }}</td>
                        <td class="p-2 text-right">{{ num(sf.tables[role].stats.active) }}<span v-if="role !== 'details' && sf.tables[role].stats.cancelled" class="block text-xs text-text-muted">{{ num(sf.tables[role].stats.cancelled) }} cancelled</span></td>
                        <td class="p-2 text-xs">{{ sf.tables[role].stats.min_date }} to {{ sf.tables[role].stats.max_date }}</td>
                        <td class="p-2 text-xs">
                            <div v-if="sf.tables[role].info.truncated" class="text-danger-fg">The file is cut short: the last incomplete record is not read.</div>
                            <div v-if="sf.tables[role].info.codepage !== '0x03'" class="text-warning-fg">Code page {{ sf.tables[role].info.codepage }}; read as Windows-1252.</div>
                            <div class="text-success-fg">Legacy layout ({{ sf.tables[role].fields.length }} fields)</div>
                            <div v-if="sf.tables[role].stats.non_ascii" class="text-text-muted">{{ num(sf.tables[role].stats.non_ascii) }} with accented letters (converted to UTF-8)</div>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </Card>

    <!-- 3. mapping -->
    <Card v-if="['inspected', 'mapped', 'staged', 'failed'].includes(st) && sf.funds" id="map" title="Step 3: Check the mapping" :description="b.mapped_by ? `Confirmed by ${b.mapped_by}, ${b.mapped_at}` : 'URRS has read the old files. Check that the receipts look right, and which URRS fund each old fund goes to.'" class="mb-6">
        <h3 class="mb-1 font-medium">1. Do these receipts look right?</h3>
        <div class="mb-1 overflow-x-auto">
            <table class="w-full text-xs">
                <thead><tr class="border-b border-border text-left uppercase text-text-muted"><th class="p-1">OR No.</th><th class="p-1">Date</th><th class="p-1">Payor</th><th class="p-1">Fund</th><th class="p-1 text-right">Total</th><th class="p-1">Paid by</th><th class="p-1">Collecting officer</th><th class="p-1">Cancelled</th></tr></thead>
                <tbody>
                    <tr v-for="(x, i) in samples" :key="i" class="border-b border-border/50"><td class="p-1 font-mono">{{ x.or_no }}</td><td class="p-1">{{ x.or_date }}</td><td class="p-1">{{ x.payor }}</td><td class="p-1">{{ x.fund_no }}</td><td class="p-1 text-right">{{ money(x.total) }}</td><td class="p-1">{{ { 1: 'Cash', 2: 'Check', 3: 'Money Order' }[x.trans_type] ?? 'Unknown' }}</td><td class="p-1">{{ x.col_off }}</td><td class="p-1">{{ x.cancelled ? 'Yes' : '' }}</td></tr>
                </tbody>
            </table>
        </div>
        <p class="mb-4 text-xs text-text-muted">If names show odd characters (such as Ã± instead of ñ), or dates or amounts look wrong, do not continue: choose another folder.</p>
        <h3 class="mb-1 font-medium">2. Which URRS fund does each old fund go to?</h3>
        <p class="mb-2 text-xs text-text-muted">Where an old fund has the same number and name as a URRS fund, it is chosen for you; check it anyway. Choose "Do not import" only for receipts that must stay in the old system.</p>
        <form @submit.prevent="saveMapping">
            <table class="mb-3 w-full text-sm">
                <thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">Old fund</th><th class="p-2 text-right">Receipts</th><th class="p-2">URRS fund</th><th class="p-2">Check</th></tr></thead>
                <tbody>
                    <tr v-for="[lf, info] in legacyFunds" :key="lf" class="border-b border-border/50">
                        <td class="p-2"><strong>{{ lf }}</strong> {{ info.desc }}</td>
                        <td class="p-2 text-right">{{ num(info.count) }}</td>
                        <td class="p-2"><Select v-model="pick[lf]" :invalid="!pick[lf]" :aria-label="`URRS fund for old fund ${lf}`"><option value="">Choose a fund…</option><option v-for="(d, n) in funds" :key="n" :value="n">{{ n }} · {{ d }}</option><option :value="fundSkip">Do not import these receipts</option></Select></td>
                        <td class="p-2 text-xs"><Badge :tone="fundStatus(lf, info)[0]">{{ fundStatus(lf, info)[1] }}</Badge></td>
                    </tr>
                </tbody>
            </table>
            <details class="mb-3 text-xs">
                <summary class="cursor-pointer">Technical details: how each old field is stored in URRS</summary>
                <ul class="mt-1 list-disc pl-5 text-text-muted">
                    <li>ORNO as it is: an OR number already in URRS is never overwritten. ORDATE is the OR date and the original date.</li>
                    <li>AGENCY, PAYOR, COLOFF: Windows-1252 text converted to UTF-8. FUND_NO, FUNDDESC: by the fund choices above; the old values are kept in the import record.</li>
                    <li>TOTAL as it is, never recalculated; a total that differs from its lines goes to review. TRANSTYP 1/2/3 = Cash/Check/Money Order, anything else is rejected.</li>
                    <li>CANCEL: cancelled receipts are imported as cancelled; records deleted in the old system are not imported.</li>
                    <li>ORDET: CODE, NATURE, AMOUNT as they are; an amount without a code is imported under {{ unclassified }}. DESCRIPT rows are joined to the line they continue.</li>
                </ul>
            </details>
            <h3 class="mb-1 font-medium">3. Confirm</h3>
            <Checkbox id="mapOk" v-model="mapOk" label="I checked the receipts and the funds above." />
            <p v-if="st !== 'inspected'" class="my-1 text-xs text-text-muted">Confirming again discards the validation and the review decisions; you will validate again.</p>
            <Button type="submit" class="mt-2" :disabled="openFunds > 0 || !mapOk || !can('legacy.import')">{{ b.mapped_by ? 'Confirm the mapping again' : 'Confirm the mapping' }}</Button>
            <span class="ml-2 text-sm" :class="openFunds ? 'text-danger-fg' : 'text-text-muted'">{{ openFunds ? `Choose a URRS fund for ${openFunds} more old fund${openFunds === 1 ? '' : 's'} first.` : mapOk ? '' : 'Tick the box to continue.' }}</span>
        </form>
    </Card>

    <!-- 4. validate -->
    <Card v-if="['mapped', 'staged', 'failed'].includes(st)" id="validate" title="Step 4: Validate and preview" description="URRS reads every receipt in the old files and sorts it: ready to import, needs your decision, or not imported (with the reason). Nothing is added to URRS." class="mb-6">
        <p class="mb-2 text-sm">Legacy Cutoff Date: <strong>{{ cutoff ?? 'not set' }}</strong>. Receipts dated on or before it are read; later ones were made in URRS and sent to the old system, so they are left out.</p>
        <Alert v-if="!cutoff" tone="warning" class="mb-2">The Legacy Cutoff Date is not set. An administrator sets it in <Link href="/settings" class="underline">System Settings</Link>.</Alert>
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="validate">
            <div><label for="startDate" class="block text-sm font-medium">Import Starting Date</label><input id="startDate" v-model="startDate" type="date" required class="rounded border border-border px-2 py-1 text-sm" /></div>
            <Button type="submit" :disabled="!cutoff || validating || !can('legacy.import')">{{ validating ? 'Reading and sorting…' : st === 'staged' ? 'Validate again' : 'Validate and preview' }}</Button>
        </form>
        <p class="mt-1 text-xs text-text-muted">The first OR date to import; receipts dated before it are left out. There is no end date: URRS finds the latest eligible receipt in the old files.</p>
        <p v-if="changed" class="mt-1 text-sm text-warning-fg">The date was changed. The results below are still for the date last validated: press Validate again.</p>
    </Card>

    <!-- summary -->
    <section v-if="sum.categories" id="summary" class="mb-6">
        <h2 class="mb-3 text-lg font-semibold">{{ st === 'completed' ? 'What was found (as validated)' : 'What was found' }}</h2>
        <Card v-if="sum.start_date" class="mb-3">
            <dl class="grid gap-3 text-sm sm:grid-cols-4">
                <div><dt class="text-xs text-text-muted">Import Starting Date</dt><dd class="font-semibold">{{ sum.start_date }}</dd></div>
                <div><dt class="text-xs text-text-muted">Latest eligible OR date found</dt><dd class="font-semibold">{{ sum.latest_eligible ?? 'None' }}</dd><dd class="text-xs text-text-muted">Cutoff: {{ sum.cutoff }}</dd></div>
                <div><dt class="text-xs text-text-muted">Left out: before the starting date</dt><dd class="font-semibold">{{ num(sum.reasons?.before_start) }}</dd></div>
                <div><dt class="text-xs text-text-muted">Missing or invalid OR date</dt><dd class="font-semibold">{{ num(sum.reasons?.bad_date) }}</dd><dd class="text-xs text-text-muted">rejected</dd></div>
            </dl>
            <Alert v-if="st === 'staged' && sum.categories.eligible === 0" tone="warning" class="mt-3">No eligible receipts were found dated on or after {{ sum.start_date }}.<span v-if="sum.latest_eligible"> The latest eligible OR date in this source is {{ sum.latest_eligible }}.</span> Choose an earlier starting date and validate again.</Alert>
            <p v-else-if="sum.first_eligible && sum.first_eligible > sum.start_date" class="mt-2 text-xs text-text-muted">The first eligible receipt on or after the starting date is dated <strong>{{ sum.first_eligible }}</strong>.</p>
        </Card>
        <div class="mb-4 grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
            <Card v-for="t in [['Legacy receipts read', num(sum.source_receipts), `${sum.min_date} to ${sum.max_date}`], ['Eligible', num(sum.categories.eligible), `${money(sum.eligible_total)} · ${num(sum.eligible_lines)} lines`], ['To review', num(sum.categories.review), review ? `${num(review.undecided[0])} undecided` : money(sum.review_total)], ['Excluded', num(sum.categories.excluded), 'before the start, after the cutoff, deleted, or already imported'], ['Rejected', num(sum.categories.rejected), 'cannot be stored as they are'], ['Unclassified lines', num(sum.unclassified_lines), `${money(sum.unclassified_amount)} under ${unclassified}`]]" :key="t[0]">
                <p class="text-xs text-text-muted">{{ t[0] }}</p><p class="text-lg font-semibold">{{ t[1] }}</p><p class="text-xs text-text-muted">{{ t[2] }}</p>
            </Card>
        </div>
        <div class="grid gap-4 lg:grid-cols-5">
            <Card title="Receipts that are not simply imported, and why" class="lg:col-span-3">
                <table class="w-full text-sm"><tbody>
                    <template v-for="(def, rc) in reasons" :key="rc">
                        <tr v-if="sum.reasons?.[rc]" class="border-b border-border/50">
                            <td class="p-2"><Badge :tone="tone(def[0])" class="mr-1">{{ def[0] }}</Badge>
                                <button v-if="st === 'staged' && def[0] === 'review'" type="button" class="underline" @click="visit({ reason: rc, decision: '', rpage: 1 })">{{ guide[rc]?.[0] ?? def[1] }}</button>
                                <Link v-else :href="`${base}?category=${def[0]}${st === 'staged' ? '' : '&reason=' + rc}#receipts`" class="underline">{{ def[1] }}</Link></td>
                            <td class="p-2 text-right">{{ num(sum.reasons[rc]) }}</td>
                        </tr>
                    </template>
                    <template v-for="(l, nc) in notes" :key="nc"><tr v-if="sum.notes?.[nc]" class="border-b border-border/50 text-text-muted"><td class="p-2"><Badge tone="neutral" class="mr-1">Note</Badge>{{ l }}</td><td class="p-2 text-right">{{ num(sum.notes[nc]) }}</td></tr></template>
                </tbody></table>
            </Card>
            <Card title="Eligible, by fund and year" class="lg:col-span-2">
                <table class="w-full text-sm"><tbody>
                    <tr v-for="(x, f) in sum.by_fund" :key="f" class="border-b border-border/50"><th class="p-1 text-left">Fund {{ f }}</th><td class="p-1 text-right">{{ num(x.n) }}</td><td class="p-1 text-right">{{ money(x.total) }}</td></tr>
                    <tr v-for="(x, y) in sum.by_year" :key="y" class="border-b border-border/50 text-xs"><td class="p-1">{{ y }}</td><td class="p-1 text-right">{{ num(x.n) }}</td><td class="p-1 text-right">{{ money(x.total) }}</td></tr>
                </tbody></table>
                <p class="mt-2 text-xs text-text-muted">Detail rows read {{ num(sum.lines?.rows) }}: {{ num(sum.padding_rows) }} blank rows dropped, {{ num(sum.merged_rows) }} description rows joined, {{ num(sum.lines?.deleted) }} deleted, {{ num(sum.lines?.orphan) }} with no receipt header ({{ money(sum.lines?.orphan_total) }}, not importable). Headers in both files: {{ num(sum.headers?.repeated_identical) }} identical, {{ num(sum.headers?.repeated_differs) }} different. Total of all receipts read (not cancelled): {{ money(sum.source_total) }}.</p>
            </Card>
        </div>
    </section>

    <!-- 5. what to do + review -->
    <template v-if="st === 'staged' && review">
        <Card title="What to do now" description="Three things, in this order. Nothing is added to URRS until you press Import in step 3." class="mb-6">
            <ol class="space-y-2 text-sm">
                <li><strong>1. Decide the receipts that need your review.</strong>
                    <span v-if="nRev === 0"> No receipt needs a review. Nothing to do here.</span>
                    <span v-else> {{ num(decided) }} of {{ num(nRev) }} decided<span v-if="undec"> · {{ num(undec) }} still need your decision.</span><span v-else>. All done.</span></span>
                    <div v-if="nRev" class="mt-1 h-2 max-w-sm overflow-hidden rounded bg-border"><div class="h-full bg-success" :style="{ width: pct + '%' }"></div></div></li>
                <li><strong>2. Have a recent backup of URRS.</strong> <span :class="backup.ok ? 'text-success-fg' : 'text-danger-fg'">{{ backup.message }}</span>
                    <span class="block text-xs text-text-muted">URRS needs a verified backup made in the last {{ backupHours }} hours, so the database can be put back exactly as it was if anything goes wrong.</span>
                    <template v-if="!backup.ok"><Button v-if="canBackup" class="mt-1" variant="outline" @click="backupNow">Make a backup now</Button><span v-else class="block text-xs">You do not have the Backup &amp; Restore permission. Ask a user who has it to make a backup, then reload this page.</span></template></li>
                <li><strong>3. Confirm and import.</strong> <span :class="blockers.length ? 'text-text-muted' : 'text-success-fg'">{{ blockers.length ? 'Opens when the steps above are done.' : 'Ready. Check what will be imported, tick the box and press Import.' }}</span></li>
            </ol>
        </Card>

        <Card v-if="nRev > 0" id="review" title="Step 1: Decide the receipts that need your review" :description="`${num(decided)} of ${num(nRev)} decided`" class="mb-6">
            <p class="mb-3 text-sm text-text-muted">For each receipt choose <strong>Import</strong> (bring it into URRS as it is) or <strong>Skip</strong> (leave it only in the old system). You can change a choice any time before the import. A receipt with two problems appears under both.</p>
            <h3 class="mb-2 font-medium">Why these receipts need a look</h3>
            <div class="mb-4 grid gap-3 lg:grid-cols-2">
                <div v-for="(g, rc) in groups" :key="rc" class="rounded border border-border border-l-4 p-3" :class="g.undecided ? 'border-l-warning' : 'border-l-success'">
                    <p class="font-medium">{{ guide[rc]?.[0] ?? reasons[rc]?.[1] }} <Badge tone="neutral">{{ num(g.total) }}</Badge></p>
                    <p v-if="guide[rc]?.[1]" class="text-sm text-text-muted">{{ guide[rc][1] }}</p>
                    <p v-if="guide[rc]?.[2]" class="text-sm"><strong>What to check:</strong> {{ guide[rc][2] }}</p>
                    <p v-if="suggestions[rc]" class="my-1 text-xs"><Badge tone="warning">Usually: {{ suggestions[rc] === 'import' ? 'Import' : 'Skip' }}</Badge></p>
                    <p class="my-1 text-xs text-text-muted">{{ num(g.import) }} Import · {{ num(g.skip) }} Skip · {{ num(g.undecided) }} not decided</p>
                    <div class="flex flex-wrap gap-2">
                        <Button variant="outline" @click="visit({ reason: rc, decision: '', rpage: 1 })">Show these</Button>
                        <Button v-if="reasons[rc]?.[2] && g.importable > 0" variant="outline" @click="bulkReason(rc, 'import')">Import all</Button>
                        <Button variant="outline" @click="bulkReason(rc, 'skip')">Skip all</Button>
                    </div>
                </div>
            </div>
            <h3 id="reviewList" class="mb-2 font-medium">The receipts</h3>
            <div class="mb-2 flex flex-wrap gap-2 text-sm">
                <button v-for="[k, l, n] in [['undecided', 'Not decided yet', review.undecided[0]], ['import', 'Marked Import', review.import[0]], ['skip', 'Marked Skip', review.skip[0]], ['', 'All to review', nRev]]" :key="k" type="button" class="rounded-full border px-3 py-1" :class="decision === k ? 'border-primary bg-primary text-white' : 'border-border'" @click="visit({ decision: k, rpage: 1 })">{{ l }} ({{ num(n) }})</button>
                <button v-if="reason" type="button" class="text-primary underline" @click="visit({ reason: undefined, rpage: 1 })">Only "{{ reasonLabel(reason) }}": show every reason</button>
            </div>
            <Alert v-if="decision === 'undecided' && undec === 0" tone="success" class="mb-2">Every receipt to review is decided. You can still change a choice under "Marked Import" or "Marked Skip".</Alert>
            <div v-if="rrows.length" class="mb-2 flex flex-wrap items-center gap-2 rounded bg-surface-muted p-2 text-sm">
                <span>{{ picked.length ? `${picked.length} receipt${picked.length === 1 ? '' : 's'}` : 'No receipt' }} ticked</span>
                <Button variant="outline" :disabled="!picked.length" @click="decide('import', picked)">Import the ticked</Button>
                <Button variant="outline" :disabled="!picked.length" @click="decide('skip', picked)">Skip the ticked</Button>
                <Button variant="ghost" :disabled="!picked.length" @click="decide('clear', picked)">Undo their choice</Button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2"><input v-model="allPicked" type="checkbox" aria-label="Tick all" /></th><th class="p-2">OR No. and date</th><th class="p-2">Payor</th><th class="p-2 text-right">Total</th><th class="p-2">Why it needs a look</th><th class="p-2">Your decision</th></tr></thead>
                    <tbody>
                        <tr v-for="r in rrows" :key="r.id" class="border-b border-border/50 align-top">
                            <td class="p-2"><input v-model="picked" type="checkbox" :value="r.id" :aria-label="`Tick OR ${r.or_no}`" /></td>
                            <td class="p-2"><span class="font-mono">{{ r.or_no }}</span><Badge v-if="r.cancelled" tone="danger" class="ml-1">Cancelled</Badge><span class="block text-xs text-text-muted">{{ r.or_date }} · Fund {{ r.fund_no }}</span></td>
                            <td class="p-2">{{ r.header.payor }}
                                <details class="text-xs"><summary>{{ r.line_count }} line{{ Number(r.line_count) === 1 ? '' : 's' }}</summary><ul class="pl-4"><li v-for="(l, i) in r.lines" :key="i"><strong>{{ l.code }}</strong> {{ l.nature }}: {{ money(l.amount) }}<span v-if="l.descript" class="block whitespace-pre-line text-text-muted">{{ l.descript }}</span></li></ul></details></td>
                            <td class="p-2 text-right">{{ money(r.total) }}<span v-if="Math.abs(r.total - r.line_total) >= 0.005" class="block text-xs text-danger-fg">lines add up to {{ money(r.line_total) }}</span></td>
                            <td class="p-2 text-xs"><div v-for="x in reviewReasons(r)" :key="x">{{ reasonLabel(x) }}</div><div v-if="r.notes" class="text-text-muted">{{ r.notes }}</div></td>
                            <td class="p-2 whitespace-nowrap">
                                <Button v-if="Number(r.can_import) === 1" :variant="r.decision === 'import' ? 'primary' : 'outline'" :aria-pressed="r.decision === 'import'" @click="one('import', r.id)">Import</Button>
                                <span v-else class="mr-1 text-xs text-text-muted">Already in URRS: skip only.</span>
                                <Button :variant="r.decision === 'skip' ? 'primary' : 'outline'" :aria-pressed="r.decision === 'skip'" class="ml-1" @click="one('skip', r.id)">Skip</Button>
                                <button v-if="r.decision" type="button" class="ml-1 text-xs text-primary underline" @click="one('clear', r.id)">Undo choice</button>
                                <span v-if="r.decided_by" class="block text-xs text-text-muted">by {{ r.decided_by }}</span>
                            </td>
                        </tr>
                        <tr v-if="!rrows.length"><td colspan="6" class="p-4 text-center text-text-muted">No receipt in this list.</td></tr>
                    </tbody>
                </table>
            </div>
            <div v-if="rpages > 1" class="mt-3 flex items-center justify-center gap-3 text-sm"><Button variant="outline" :disabled="rpage <= 1" @click="visit({ rpage: rpage - 1 })">Previous</Button><span>Page {{ rpage }} of {{ rpages }} ({{ num(rcount) }})</span><Button variant="outline" :disabled="rpage >= rpages" @click="visit({ rpage: rpage + 1 })">Next</Button></div>
        </Card>
    </template>

    <!-- receipts list -->
    <Card v-if="['staged', 'completed', 'failed', 'partially_undone', 'undone'].includes(st) && sum.categories" id="receipts" title="Receipts" class="mb-6">
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap gap-2 text-sm"><button v-for="(l, k) in catTabs" :key="k" type="button" class="rounded-full border px-3 py-1" :class="category === k ? 'border-primary bg-primary text-white' : 'border-border'" @click="router.get(base, { category: k || undefined }, { preserveScroll: true })">{{ l }}<template v-if="k !== ''"> ({{ num(sum.categories[k]) }})</template></button></div>
            <div class="text-sm"><a :href="`${base}/report?kind=exceptions`" class="text-primary underline">Download the exceptions (CSV)</a> · <a :href="`${base}/report?kind=all`" class="text-primary underline">every receipt (CSV)</a></div>
        </div>
        <p v-if="reason && st !== 'staged'" class="mb-2 text-sm">Showing: <strong>{{ reasonLabel(reason) }}</strong> · <Link :href="`${base}?category=${category}#receipts`" class="underline">show all reasons</Link></p>
        <p v-if="st === 'staged' && (category === '' || category === 'review')" class="text-sm text-text-muted">Choose a list above. These receipts need no decision: the eligible ones are imported, the others are not.</p>
        <div v-else class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">OR No.</th><th class="p-2">Date</th><th class="p-2">Fund</th><th class="p-2">Payor</th><th class="p-2 text-right">Total</th><th class="p-2">Lines</th><th class="p-2">Why</th><th class="p-2">Outcome</th></tr></thead>
                <tbody>
                    <tr v-if="!rows.length"><td colspan="8" class="p-4 text-center text-text-muted">No receipts here.</td></tr>
                    <tr v-for="r in rows" :key="r.id" class="border-b border-border/50 align-top">
                        <td class="p-2 whitespace-nowrap"><Link v-if="r.header_id" :href="`/or/${r.header_id}`" class="font-mono text-primary underline">{{ r.or_no }}</Link><span v-else class="font-mono">{{ r.or_no }}</span><Badge v-if="r.cancelled" tone="danger" class="ml-1">Cancelled</Badge></td>
                        <td class="p-2 whitespace-nowrap">{{ r.or_date }}</td><td class="p-2">{{ r.fund_no }}</td><td class="p-2">{{ r.header.payor }}</td>
                        <td class="p-2 text-right">{{ money(r.total) }}<span v-if="Math.abs(r.total - r.line_total) >= 0.005" class="block text-xs text-danger-fg">lines {{ money(r.line_total) }}</span></td>
                        <td class="p-2"><details class="text-xs"><summary>{{ r.line_count }} line{{ Number(r.line_count) === 1 ? '' : 's' }}</summary><ul class="pl-4"><li v-for="(l, i) in r.lines" :key="i"><strong>{{ l.code }}</strong> {{ l.nature }}: {{ money(l.amount) }}</li></ul></details></td>
                        <td class="p-2 text-xs"><div v-for="x in r.reasons.split(',').filter(Boolean)" :key="x">{{ reasonLabel(x) }}</div><div v-if="r.notes" class="text-text-muted">{{ r.notes }}</div></td>
                        <td class="p-2 text-xs whitespace-nowrap">
                            <template v-if="r.outcome"><Badge :tone="r.outcome === 'imported' ? 'success' : 'neutral'">{{ outcomeLabel[r.outcome] ?? r.outcome }}</Badge><span v-if="r.header_id" class="block text-text-muted">URRS record #{{ r.header_id }}</span></template>
                            <Badge v-else-if="r.category === 'review'" :tone="r.decision ? (r.decision === 'import' ? 'success' : 'neutral') : 'warning'">{{ r.decision ? (r.decision === 'import' ? 'Import' : 'Skip') : 'Not decided' }}</Badge>
                            <span v-else-if="r.category === 'eligible'" class="text-success-fg">Will be imported</span><span v-else class="text-text-muted">Not imported</span>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-if="pages > 1" class="mt-3 flex items-center justify-center gap-3 text-sm"><Button variant="outline" :disabled="page <= 1" @click="browse({ page: page - 1 })">Previous</Button><span>Page {{ page }} of {{ pages }} ({{ num(count) }})</span><Button variant="outline" :disabled="page >= pages" @click="browse({ page: page + 1 })">Next</Button></div>
        </div>
    </Card>

    <!-- confirm -->
    <Card v-if="st === 'staged' && review" id="confirm" title="Step 3: Confirm and import" class="mb-6">
        <h3 class="mb-1 font-medium">What will happen</h3>
        <ul class="mb-3 list-disc pl-5 text-sm">
            <li>Only receipts dated on or after the Import Starting Date, <strong>{{ sum.start_date }}</strong>.</li>
            <li><strong>{{ num(toImport) }}</strong> receipts (₱{{ money(toTotal) }}, not counting cancelled receipts) will be added: {{ num(sum.categories.eligible) }} with no problems and {{ num(review.import[0]) }} you marked Import.</li>
            <li>{{ num(review.skip[0]) }} you marked Skip stay only in the old system; {{ num(sum.categories.excluded + sum.categories.rejected) }} are not imported at all (excluded or rejected). {{ num(undec) }} have no decision yet.</li>
            <li>Imported receipts keep their OR numbers and dates and appear in reports. They cannot be printed, edited, cancelled or deleted. Everything is imported in one step, all or nothing, and the whole import can be undone afterwards.</li>
        </ul>
        <Alert v-if="blockers.length" tone="warning" title="You cannot import yet. Still to do:" class="mb-3"><ul class="list-disc pl-5"><li v-for="x in blockers" :key="x">{{ x }}</li></ul></Alert>
        <form @submit.prevent="importNow">
            <Checkbox id="importOk" v-model="importOk" :disabled="blockers.length > 0" label="I have checked what will happen. Import these legacy receipts into URRS as read-only history." />
            <Button type="submit" class="mt-2" :disabled="blockers.length > 0 || !importOk || !can('legacy.import')">Import</Button>
            <span class="ml-2 text-sm text-text-muted">{{ importOk && !blockers.length ? 'Ready: press Import.' : 'Tick the box above to enable Import.' }}</span>
        </form>
    </Card>

    <!-- reconciliation -->
    <Card v-if="undoStates.includes(st) && res" title="Reconciliation" class="mb-6">
        <table class="mb-3 w-full max-w-3xl text-sm">
            <thead><tr class="border-b border-border text-xs uppercase text-text-muted"><th class="p-2"></th><th class="p-2 text-right">Receipts</th><th class="p-2 text-right">Amount (not cancelled)</th></tr></thead>
            <tbody>
                <tr class="border-b border-border/50"><th class="p-2 text-left">Legacy receipts read</th><td class="p-2 text-right">{{ num(sum.source_receipts) }}</td><td class="p-2 text-right">{{ money(sum.source_total) }}</td></tr>
                <tr class="border-b border-border/50"><th class="p-2 text-left">Eligible</th><td class="p-2 text-right">{{ num(sum.categories.eligible) }}</td><td class="p-2 text-right">{{ money(sum.eligible_total) }}</td></tr>
                <tr class="border-b border-border/50"><th class="p-2 text-left">Review: imported by decision</th><td class="p-2 text-right">{{ num(res.imported - sum.categories.eligible) }}</td><td class="p-2 text-right">{{ money(res.total - sum.eligible_total) }}</td></tr>
                <tr class="border-b border-border/50"><th class="p-2 text-left">Review: skipped by decision</th><td class="p-2 text-right">{{ num(res.skipped) }}</td><td class="p-2 text-right">{{ money(res.skipped_total) }}</td></tr>
                <tr class="border-b border-border/50"><th class="p-2 text-left">Excluded / rejected</th><td class="p-2 text-right">{{ num(sum.categories.excluded + sum.categories.rejected) }}</td><td></td></tr>
                <tr class="border-b border-border/50 bg-success-bg"><th class="p-2 text-left">Imported into URRS (re-read from the database)</th><td class="p-2 text-right font-bold">{{ num(res.imported) }}</td><td class="p-2 text-right font-bold">{{ money(res.total) }}</td></tr>
                <tr><th class="p-2 text-left">Their lines</th><td class="p-2 text-right">{{ num(res.lines) }}</td><td class="p-2 text-right">{{ money(res.line_total) }}</td></tr>
            </tbody>
        </table>
        <div class="grid gap-4 md:grid-cols-2">
            <table class="w-full text-xs"><thead><tr class="border-b border-border"><th class="p-1 text-left">Fund</th><th class="p-1 text-right">Receipts</th><th class="p-1 text-right">Amount</th></tr></thead><tbody><tr v-for="(x, f) in res.by_fund" :key="f"><td class="p-1">{{ f }}</td><td class="p-1 text-right">{{ num(x.n) }}</td><td class="p-1 text-right">{{ money(x.total) }}</td></tr></tbody></table>
            <table class="w-full text-xs"><thead><tr class="border-b border-border"><th class="p-1 text-left">Year</th><th class="p-1 text-right">Receipts</th><th class="p-1 text-right">Amount</th></tr></thead><tbody><tr v-for="(x, y) in res.by_year" :key="y"><td class="p-1">{{ y }}</td><td class="p-1 text-right">{{ num(x.n) }}</td><td class="p-1 text-right">{{ money(x.total) }}</td></tr></tbody></table>
        </div>
        <p class="mt-2 text-xs text-text-muted">Header totals and line totals are both shown: a receipt whose total differed from its lines was imported only by decision, with both kept as they were.</p>
    </Card>

    <!-- undo -->
    <Card v-if="undoStates.includes(st)" id="undo" title="Undo this import" class="mb-6">
        <p class="mb-2 text-sm">Undo status: <strong>{{ rollbackLabels[rbs] ?? rbs }}</strong><span v-if="Number(b.n_removed)"> · {{ num(b.n_removed) }} receipts removed so far</span>. <span class="text-text-muted">{{ b.rollback_summary }}</span></p>
        <p class="mb-3 text-xs text-text-muted">An undo removes exactly the receipts and lines this batch added, after checking that each is unchanged and unused. It shows a preview first and changes nothing until you confirm there.</p>
        <Button v-if="rbReady && undoEligibility[0] && can('legacy.undo')" variant="outline" :href="`${base}/undo`">Preview undo</Button>
        <span v-else class="text-sm text-text-muted">{{ !rbReady ? 'Undo is not installed on this database.' : !undoEligibility[0] ? undoEligibility[1] : 'You do not have the "Undo a legacy import" permission.' }}</span>
        <div v-if="attempts.length" class="mt-4 overflow-x-auto">
            <h3 class="mb-1 font-medium">Undo attempts</h3>
            <table class="w-full text-xs">
                <thead><tr class="border-b border-border text-left uppercase text-text-muted"><th class="p-1">When</th><th class="p-1">By</th><th class="p-1">How</th><th class="p-1">Result</th><th class="p-1 text-right">Removed</th><th class="p-1 text-right">Lines</th><th class="p-1 text-right">Kept</th><th class="p-1">Message</th></tr></thead>
                <tbody><tr v-for="a in attempts" :key="a.id" class="border-b border-border/50"><td class="p-1 whitespace-nowrap">{{ a.started_at }}</td><td class="p-1">{{ a.started_by }}</td><td class="p-1">{{ a.mode === 'all' ? `Undo All #${a.job_id}` : 'This batch' }}</td><td class="p-1">{{ { running: 'Running', completed: 'Complete', partial: 'Partial', blocked: 'Blocked', failed: 'Failed, nothing changed' }[a.status] ?? a.status }}</td><td class="p-1 text-right">{{ num(a.n_removed) }}</td><td class="p-1 text-right">{{ num(a.n_removed_lines) }}</td><td class="p-1 text-right">{{ num(a.n_blocked) }}</td><td class="p-1">{{ a.message }}</td></tr></tbody>
            </table>
        </div>
    </Card>

    <details class="mb-6 rounded border border-border p-3 text-sm">
        <summary class="cursor-pointer font-medium">Batch details</summary>
        <dl class="mt-2 grid gap-1 sm:grid-cols-[12rem_1fr]">
            <dt class="text-text-muted">File</dt><dd>{{ b.source_name }} ({{ num(b.source_size) }} bytes)</dd>
            <dt class="text-text-muted">SHA-256</dt><dd class="break-all font-mono text-xs">{{ b.source_sha256 }}</dd>
            <dt class="text-text-muted">Folder used</dt><dd>{{ b.source_folder ?? '(not chosen yet)' }}</dd>
            <dt class="text-text-muted">Import Starting Date used</dt><dd>{{ sum.start_date ?? '(not validated yet)' }}</dd>
            <dt class="text-text-muted">Legacy Cutoff Date used</dt><dd>{{ b.cutoff_date ?? '(not validated yet)' }}</dd>
            <dt class="text-text-muted">Mapping confirmed</dt><dd>{{ b.mapped_by ? `${b.mapped_by}, ${b.mapped_at}` : '—' }}</dd>
            <dt class="text-text-muted">Import confirmed</dt><dd>{{ b.confirmed_by ? `${b.confirmed_by}, ${b.confirmed_at}${b.backup_job_id ? ` (backup #${b.backup_job_id})` : ''}` : '—' }}</dd>
            <dt class="text-text-muted">Completed</dt><dd>{{ b.completed_at ?? '—' }}</dd>
            <dt class="text-text-muted">Files</dt><dd>{{ b.files_deleted_at ? `Deleted ${b.files_deleted_at}` : `Kept in storage/app/legacy_imports/${b.batch_code}` }}</dd>
        </dl>
    </details>

    <details v-if="trail.length" class="mb-6 rounded border border-border p-3 text-sm">
        <summary class="cursor-pointer font-medium">Audit trail of this batch</summary>
        <table class="mt-2 w-full text-xs"><thead><tr class="border-b border-border text-left uppercase text-text-muted"><th class="p-1">When</th><th class="p-1">Who</th><th class="p-1">What</th></tr></thead><tbody><tr v-for="a in trail" :key="a.id" class="border-b border-border/50"><td class="p-1 whitespace-nowrap">{{ a.created_at }}</td><td class="p-1">{{ a.username }}</td><td class="p-1">{{ auditLabels[a.event_type] ?? a.event_type }}</td></tr></tbody></table>
    </details>
</template>
