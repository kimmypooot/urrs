<script setup>
import FileInput from '@cscro8/ui/Components/Forms/FileInput.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import Switch from '@cscro8/ui/Components/Forms/Switch.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** Backup & Restore: a backup to download now, the seed lists, and restoring from a backup file. */
defineProps({ stats: { type: Array, required: true }, lastRestore: { type: Object, default: null } });

const form = useForm({ sql_file: null, confirm_text: '', include_users: false });
const restore = async () => {
    const ok = await confirm({ title: 'Restore the database?', text: 'Every table in the file replaces the current one. Receipts made since the backup will no longer be here. URRS first makes a backup of the database as it is now, so this can take a minute or more.', tone: 'danger', confirmText: 'Restore' });
    if (ok) form.post('/backup/restore', { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() });
};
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

    <Card title="Restore from a backup file" description="Accepts .sql and .sql.gz files made by this system.">
        <Alert tone="warning" class="mb-4">The file is checked in full before anything changes. A file with any statement the system does not produce itself is refused and nothing is touched. A restore replaces the data, so URRS first backs up the database as it is now; if that backup cannot be made, nothing is restored.</Alert>
        <Alert v-if="lastRestore" :tone="lastRestore.failed ? 'danger' : 'info'" :title="lastRestore.failed ? 'The last restore did not finish' : 'Last restore'" class="mb-4">
            <p class="wrap-anywhere">{{ lastRestore.file }}, by {{ lastRestore.by }} on {{ when(lastRestore.at) }}.</p>
            <p v-if="lastRestore.safety_backup" class="wrap-anywhere">The database as it was before is in <strong>{{ lastRestore.safety_backup }}</strong>, listed under Automated backups. {{ lastRestore.failed ? 'Restore that file before continuing.' : 'Restore that file to undo this one.' }}</p>
        </Alert>
        <form class="max-w-xl space-y-4" @submit.prevent="restore">
            <FormGroup id="sql_file" label="Backup file" :error="form.errors.sql_file">
                <FileInput id="sql_file" v-model="form.sql_file" accept=".sql,.gz" :invalid="Boolean(form.errors.sql_file)" />
            </FormGroup>
            <Switch id="include_users" v-model="form.include_users" label="Include user accounts" description="Off by default: the accounts on this server stay as they are." />
            <TextInput id="confirm_text" v-model="form.confirm_text" label="Type RESTORE to confirm" autocomplete="off" :error="form.errors.confirm_text" />
            <Button type="submit" variant="danger" :disabled="form.processing || !form.sql_file">Restore database</Button>
        </form>
    </Card>
</template>
