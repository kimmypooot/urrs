<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import Switch from '@cscro8/ui/Components/Forms/Switch.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** Automated Backups: the schedule, the backups kept on this server, and what needs attention. */
const props = defineProps({
    settings: { type: Object, required: true },
    activeRoot: { type: String, required: true },
    lastRun: { type: String, default: null },
    slowMinutes: { type: Number, default: null },
    upcoming: { type: Array, required: true },
    jobs: { type: Array, required: true },
    alerts: { type: Array, required: true },
    minKeep: { type: Number, required: true },
});

const form = useForm({ ...props.settings, retention_confirm: '' });
const save = () => form.put('/backup/automated', { preserveScroll: true });

const running = useForm({});
const runNow = async () => {
    if (await confirm({ title: 'Make a backup now?', text: 'It is made and checked before this page answers, which can take a minute.', confirmText: 'Make backup' })) running.post('/backup/automated/run', { preserveScroll: true });
};
const retry = (j) => running.post(`/backup/automated/${j.id}/retry`, { preserveScroll: true });
const dismiss = (a) => router.post(`/backup/automated/alerts/${a.id}`, {}, { preserveScroll: true });

const size = (b) => (b === null ? '—' : b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB');
const tone = (j) => (j.status === 'success' ? (j.verification === 'failed' ? 'danger' : 'success') : j.status === 'failed' ? 'danger' : 'neutral');
const label = (j) => (j.status === 'success' ? (j.verification === 'file_checked' || j.verification === 'restore_verified' ? 'Made and checked' : 'Check failed') : j.status === 'failed' ? 'Failed' : j.status === 'running' ? 'Running' : 'Waiting');
</script>

<template>
    <Head title="Automated Backups" />

    <PageHeader title="Automated Backups" description="Backups made on schedule and kept on this server." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Backup & Restore', href: '/backup' }, { label: 'Automated' }]">
        <template #actions>
            <Button icon="plus" :disabled="running.processing" @click="runNow">Make a backup now</Button>
        </template>
    </PageHeader>

    <Alert v-for="a in alerts" :key="a.id" :tone="a.level" class="mb-3">
        <div class="flex items-start justify-between gap-3"><span>{{ a.message }} <span v-if="a.repeats" class="text-xs text-text-muted">(repeated {{ a.repeats }} times)</span></span><Button variant="ghost" @click="dismiss(a)">Dismiss</Button></div>
    </Alert>
    <Alert v-if="settings.enabled && !lastRun" tone="warning" class="mb-3">The scheduled task has never run on this server. Backups are made only when it runs: see the Deployment guide.</Alert>
    <Alert v-if="slowMinutes" tone="info" class="mb-3">The scheduled task runs about every {{ slowMinutes }} minutes, so a daily backup may be made up to that late.</Alert>

    <div class="mb-6 grid gap-6 lg:grid-cols-3">
        <Card title="Schedule and settings" class="lg:col-span-2">
            <form class="space-y-4" @submit.prevent="save">
                <Switch id="enabled" v-model="form.enabled" label="Automatic backups" description="One at each reporting-period end (the 20th, and Dec 31) and each month end." />
                <div class="grid gap-4 sm:grid-cols-2">
                    <TextInput id="due_time" v-model="form.due_time" label="Time on those dates" type="time" :error="form.errors.due_time" />
                    <TextInput id="storage_root" v-model="form.storage_root" label="Backup folder" :placeholder="activeRoot" helper-text="Leave empty for the default. Must be outside the public folder." :error="form.errors.storage_root" />
                </div>
                <Switch id="daily_enabled" v-model="form.daily_enabled" label="Also back up every day" />
                <TextInput v-if="form.daily_enabled" id="daily_time" v-model="form.daily_time" label="Daily time" type="time" :error="form.errors.daily_time" class="max-w-xs" />
                <Switch id="compress" v-model="form.compress" label="Compress backups (.sql.gz)" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <TextInput id="notify_email" v-model="form.notify_email" label="Email for alerts" type="email" helper-text="Optional. Alerts always show here and on the dashboard." :error="form.errors.notify_email" />
                    <Switch id="notify_success" v-model="form.notify_success" label="Also tell me when a backup succeeds" />
                </div>

                <div class="rounded-md border border-border p-3">
                    <Switch id="retention_enabled" v-model="form.retention_enabled" label="Delete old backups automatically" :description="`Only backups confirmed good are ever deleted, and at least the newest ${form.retention_keep_min} are always kept.`" />
                    <div v-if="form.retention_enabled" class="mt-3 grid gap-4 sm:grid-cols-2">
                        <TextInput id="m" v-model="form.retention_scheduled_months" label="Keep scheduled backups (months)" type="number" min="1" :error="form.errors.retention_scheduled_months" />
                        <TextInput id="d" v-model="form.retention_manual_days" label="Keep manual backups (days)" type="number" min="1" :error="form.errors.retention_manual_days" />
                        <TextInput id="dd" v-model="form.retention_daily_days" label="Keep daily backups (days)" type="number" min="1" :error="form.errors.retention_daily_days" />
                        <TextInput id="k" v-model="form.retention_keep_min" label="Always keep the newest" type="number" :min="minKeep" :error="form.errors.retention_keep_min" />
                        <TextInput v-if="!settings.retention_enabled" id="rc" v-model="form.retention_confirm" label="Type ENABLE to confirm" autocomplete="off" :error="form.errors.retention_confirm" />
                    </div>
                </div>
                <Button type="submit" :disabled="form.processing">Save settings</Button>
            </form>
        </Card>

        <div class="space-y-6">
            <Card title="Coming up">
                <ul v-if="upcoming.length" class="divide-y divide-border text-sm">
                    <li v-for="e in upcoming" :key="e.label + e.at" class="flex justify-between py-1.5"><span>{{ e.label }}</span><span class="text-text-muted">{{ e.at }}</span></li>
                </ul>
                <p v-if="!settings.enabled" class="mt-2 text-xs text-text-muted">Automatic backups are off.</p>
            </Card>
            <Card title="Where they are kept"><p class="break-all text-sm">{{ activeRoot }}</p><p class="mt-1 text-xs text-text-muted">Last scheduled pass: {{ lastRun ?? 'never' }}</p></Card>
        </div>
    </div>

    <Card title="Backups">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">For</th><th class="p-2">Kind</th><th class="p-2">Made</th><th class="p-2">File</th><th class="p-2 text-right">Size</th><th class="p-2">Result</th><th class="p-2"></th></tr></thead>
                <tbody>
                    <tr v-for="j in jobs" :key="j.id" class="border-b border-border/50 align-top">
                        <td class="p-2">{{ j.cutoff }}<span v-if="j.late" class="block text-xs text-warning-fg">made late</span></td>
                        <td class="p-2">{{ j.kind }}<span v-if="j.by" class="block text-xs text-text-muted">{{ j.by }}</span></td>
                        <td class="p-2">{{ j.finished_at ?? '—' }}</td>
                        <td class="max-w-[16rem] break-all p-2 text-xs">{{ j.file ?? '—' }}</td>
                        <td class="p-2 text-right">{{ size(j.size) }}</td>
                        <td class="p-2">
                            <Badge :tone="tone(j)">{{ label(j) }}</Badge>
                            <span v-if="j.detail" class="mt-1 block text-xs text-text-muted">{{ j.detail }}</span>
                            <span v-if="j.error" class="mt-1 block text-xs text-danger-fg">{{ j.error }}</span>
                            <span v-if="j.next_attempt_at" class="block text-xs text-text-muted">Next try {{ j.next_attempt_at }}</span>
                        </td>
                        <td class="p-2 text-right whitespace-nowrap">
                            <ActionButton v-if="j.downloadable" icon="download" tone="primary" label="Download" :href="`/backup/automated/${j.id}/download`" external />
                            <ActionButton v-if="j.status === 'failed'" icon="refresh" tone="warning" label="Try again" @click="retry(j)" />
                        </td>
                    </tr>
                    <tr v-if="!jobs.length"><td colspan="7" class="p-4 text-center text-text-muted">No backups yet.</td></tr>
                </tbody>
            </table>
        </div>
    </Card>
</template>
