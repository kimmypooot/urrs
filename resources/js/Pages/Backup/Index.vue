<script setup>
import FileInput from '@cscro8/ui/Components/Forms/FileInput.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import { Deferred, Head, useForm } from '@inertiajs/vue3';
import Switch from '@cscro8/ui/Components/Forms/Switch.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/**
 * Backup & Restore: a backup to download now, the seed lists, and restoring from a backup file, which one
 * administrator asks for and another approves. `impact` is what the waiting restore would undo; it loads after the page.
 */
const props = defineProps({
    stats: { type: Array, required: true },
    lastRestore: { type: Object, default: null },
    unfinished: { type: Boolean, default: false },
    pending: { type: Object, default: null },
    impact: { type: Object, default: null },
    otherAdministrators: { type: Boolean, default: true },
});

const form = useForm({ sql_file: null, confirm_text: '', include_users: false, reason: '' });
const ask = () => form.post('/backup/restore', { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() });

const approval = useForm({ confirm_text: '' });
const approve = async () => {
    const ok = await confirm({ title: 'Restore the database now?', text: 'Every office is kept out of URRS until it is done, and the records of every office are replaced. URRS first makes a backup of the database as it is now, so this can take a minute or more.', tone: 'danger', confirmText: 'Restore' });
    if (ok) approval.transform((d) => ({ ...d, id: props.pending.id })).post('/backup/restore/approve', { preserveScroll: true, onSuccess: () => approval.reset() });
};
const withdrawal = useForm({});
const withdraw = async () => {
    const ok = await confirm({ title: 'Withdraw this restore?', text: 'Nothing is changed, and the uploaded file is deleted from the server.', confirmText: 'Withdraw' });
    if (ok) withdrawal.transform(() => ({ id: props.pending.id })).delete('/backup/restore', { preserveScroll: true });
};

const kinds = [
    { key: 'missing', title: 'Made after the backup', note: 'They would be gone. Their OR numbers are held until each office enters them again.' },
    { key: 'changed', title: 'Changed after the backup', note: 'They would go back to what they were. Shown as they are now.' },
    { key: 'deleted', title: 'Deleted after the backup', note: 'They would come back.' },
];
const peso = (amount) => '₱ ' + Number(amount ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const when = (s) => new Date(s.replace(' ', 'T')).toLocaleString('en-US', { dateStyle: 'medium', timeStyle: 'short' });
const count = (n) => Number(n).toLocaleString('en-PH');
</script>

<template>
    <Head title="Backup & Restore" />

    <PageHeader title="Backup & Restore" description="Keep a copy of the database, or put one back." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Administration' }, { label: 'Backup & Restore' }]">
        <template #actions>
            <Button variant="outline" icon="clock" href="/backup/automated">Automated backups</Button>
        </template>
    </PageHeader>

    <div class="mb-6 grid gap-6 lg:grid-cols-3">
        <Card title="Download a backup" description="The whole database as one SQL file." class="lg:col-span-1">
            <p class="mb-3 text-sm text-text-muted">It holds every record and user, so keep it somewhere safe and private.</p>
            <Button icon="download" href="/backup/download" external>Download backup</Button>
        </Card>
        <Card title="Seed export" description="Classifications, account codes and preset fees only." class="lg:col-span-1">
            <p class="mb-3 text-sm text-text-muted">For setting up a fresh installation with the same lists.</p>
            <Button variant="outline" icon="download" href="/backup/seed" external>Download seed</Button>
        </Card>
        <Card title="Records in the database">
            <ul class="max-h-40 divide-y divide-border overflow-auto text-sm">
                <li v-for="t in stats" :key="t.table" class="flex justify-between py-1"><span>{{ t.table }}</span><span class="tabular-nums text-text-muted">{{ count(t.rows) }}</span></li>
            </ul>
        </Card>
    </div>

    <Alert v-if="unfinished" tone="danger" title="The last restore did not finish" class="mb-6">URRS is closed to everyone, and only Backup & Restore opens for administrators, because the database may be half replaced. Restore the backup named below. It needs two administrators, as always.</Alert>

    <Alert v-if="lastRestore" :tone="lastRestore.failed ? 'danger' : 'info'" :title="lastRestore.failed ? 'The last restore failed' : 'Last restore'" class="mb-6">
        <p class="wrap-anywhere">{{ lastRestore.file }}, {{ lastRestore.requested_by ? `asked for by ${lastRestore.requested_by}, approved by ${lastRestore.by}` : `by ${lastRestore.by}` }} on {{ when(lastRestore.at) }}.<template v-if="lastRestore.reason"> Reason: {{ lastRestore.reason }}</template></p>
        <p v-if="lastRestore.put_back">The database was put back as it was, so nothing changed.</p>
        <p v-else-if="lastRestore.safety_backup" class="wrap-anywhere">The database as it was before is in <strong>{{ lastRestore.safety_backup }}</strong>, listed under Automated backups. {{ lastRestore.failed ? 'Restore that file before continuing.' : 'Restore that file to undo this one.' }}</p>
    </Alert>

    <Card v-if="pending" title="A restore is waiting for approval" icon="clock">
        <Alert tone="warning" class="mb-4">This replaces the records of <strong>every office</strong>. Nothing has changed yet.</Alert>
        <dl class="mb-6 grid grid-cols-[10rem_1fr] gap-y-2 text-sm">
            <dt class="text-text-muted">Backup file</dt><dd class="wrap-anywhere">{{ pending.name }}</dd>
            <dt class="text-text-muted">Backup made</dt><dd>{{ pending.made_at ? when(pending.made_at) : 'Not stated in the file' }}</dd>
            <dt class="text-text-muted">Asked for by</dt><dd>{{ pending.requested_name }} ({{ pending.requested_by }}), {{ when(pending.requested_at) }}</dd>
            <dt class="text-text-muted">Reason</dt><dd class="wrap-anywhere">{{ pending.reason }}</dd>
            <dt class="text-text-muted">User accounts</dt><dd>{{ pending.include_users ? 'Replaced too' : 'Stay as they are' }}</dd>
        </dl>

        <h3 class="mb-2 font-semibold">What would be lost</h3>
        <Deferred data="impact">
            <template #fallback>
                <div class="mb-6 space-y-2" role="status" aria-label="Comparing the backup with the records">
                    <div v-for="i in 3" :key="i" class="h-6 animate-pulse rounded bg-surface-muted" />
                </div>
            </template>
            <Alert v-if="impact?.error" tone="danger" class="mb-6">{{ impact.error }}</Alert>
            <div v-else-if="impact" class="mb-6 space-y-4 text-sm">
                <details v-for="k in kinds" :key="k.key" class="rounded border border-border p-3" :open="k.key === 'missing' && impact[k.key].count > 0">
                    <summary class="cursor-pointer font-medium">{{ k.title }}: {{ count(impact[k.key].count) }} {{ impact[k.key].count === 1 ? 'receipt' : 'receipts' }}</summary>
                    <template v-if="impact[k.key].count">
                        <p class="my-2 text-text-muted">{{ k.note }}</p>
                        <div class="max-h-72 overflow-auto">
                            <table class="w-full">
                                <thead><tr class="border-b border-border text-left"><th class="py-1 pr-3">OR Number</th><th class="pr-3">Office</th><th class="pr-3">Date</th><th class="pr-3">Payor</th><th class="text-right">Total</th></tr></thead>
                                <tbody><tr v-for="(r, index) in impact[k.key].rows" :key="index" class="border-b border-border"><td class="py-1 pr-3 font-semibold">{{ r.or_no }}</td><td class="pr-3">{{ r.office ?? '—' }}</td><td class="pr-3 whitespace-nowrap">{{ r.or_date }}</td><td class="pr-3 wrap-anywhere">{{ r.payor }}</td><td class="text-right whitespace-nowrap">{{ peso(r.total) }}</td></tr></tbody>
                            </table>
                        </div>
                        <p v-if="impact[k.key].count > impact[k.key].rows.length" class="mt-2 text-text-muted">The first {{ count(impact[k.key].rows.length) }} are shown.</p>
                    </template>
                </details>
                <table v-if="impact.counts.length" class="w-full max-w-md">
                    <caption class="mb-1 text-left text-text-muted">Records now and in the backup. Work other than receipts is not listed one by one, and must be done again.</caption>
                    <thead><tr class="border-b border-border text-left"><th class="py-1">Records</th><th class="text-right">Now</th><th class="text-right">In the backup</th></tr></thead>
                    <tbody><tr v-for="c in impact.counts" :key="c.label" class="border-b border-border"><td class="py-1">{{ c.label }}</td><td class="text-right tabular-nums">{{ count(c.now) }}</td><td class="text-right tabular-nums">{{ count(c.then) }}</td></tr></tbody>
                </table>
            </div>
        </Deferred>

        <Alert v-if="pending.own" tone="info" class="mb-4">You asked for this restore, so another administrator must approve it here within a day of asking.<template v-if="!otherAdministrators"> URRS knows no other administrator yet: someone else needs the Administrator role in IMIS, and to sign in.</template></Alert>
        <form v-else class="mb-4 max-w-xl space-y-4" @submit.prevent="approve">
            <TextInput id="approve_text" v-model="approval.confirm_text" label="Type RESTORE to approve" autocomplete="off" :error="approval.errors.confirm_text" />
            <Button type="submit" variant="danger" :disabled="approval.processing || !impact">{{ approval.processing ? 'Restoring…' : 'Approve and restore' }}</Button>
        </form>
        <Button variant="outline" :disabled="withdrawal.processing || approval.processing" @click="withdraw">Withdraw this restore</Button>
    </Card>

    <Card v-else title="Restore from a backup file" description="Accepts .sql and .sql.gz files made by this system.">
        <Alert tone="warning" class="mb-4">A restore replaces the records of <strong>every office</strong>. The file is checked in full now, but nothing changes until another administrator approves. URRS then keeps everyone out, backs up the database as it is, and restores.</Alert>
        <form class="max-w-xl space-y-4" @submit.prevent="ask">
            <FormGroup id="sql_file" label="Backup file" :error="form.errors.sql_file">
                <FileInput id="sql_file" v-model="form.sql_file" accept=".sql,.gz" :invalid="Boolean(form.errors.sql_file)" />
            </FormGroup>
            <TextInput id="reason" v-model="form.reason" label="Reason" maxlength="255" required helper-text="The other administrator sees it, and it is kept in the Audit Log." :error="form.errors.reason" />
            <Switch id="include_users" v-model="form.include_users" label="Include user accounts" description="Off by default: the accounts on this server stay as they are." />
            <TextInput id="confirm_text" v-model="form.confirm_text" label="Type RESTORE to confirm" autocomplete="off" :error="form.errors.confirm_text" />
            <Button type="submit" variant="danger" :disabled="form.processing || !form.sql_file">{{ form.processing ? 'Checking the file…' : 'Ask for this restore' }}</Button>
        </form>
    </Card>
</template>
