<script setup>
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** An Undo All job. The page calls the step endpoint until it reports the job finished; each step undoes one batch. */
const props = defineProps({ j: Object });
const num = (v) => Number(v ?? 0).toLocaleString('en-PH');
const p = reactive({ status: props.j.status, done: Number(props.j.n_done), total: Number(props.j.n_batches), complete: Number(props.j.n_complete), partial: Number(props.j.n_partial), blocked: Number(props.j.n_blocked), failed: Number(props.j.n_failed), message: props.j.message ?? '' });
const error = ref(null);
const running = ref(props.j.status === 'running');
let stopped = false;

const csrf = () => decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '');
const step = async () => {
    while (running.value && !stopped) {
        const res = await fetch(`/maintenance/legacy-import/undo-all/${props.j.id}/step`, { method: 'POST', credentials: 'same-origin', headers: { 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).catch(() => null);
        const r = res ? await res.json().catch(() => null) : null;
        if (!r || !r.ok) { error.value = r?.error ?? 'The step could not be completed. The job is kept: you can continue it.'; running.value = false; return; }
        Object.assign(p, r);
        if (r.finished) { running.value = false; router.reload({ preserveScroll: true }); return; }
        if (r.busy) await new Promise((ok) => setTimeout(ok, 2000));
    }
};
onMounted(step);
onBeforeUnmount(() => (stopped = true));
const resume = () => { error.value = null; running.value = true; step(); };
const stop = () => { stopped = true; running.value = false; router.post(`/maintenance/legacy-import/undo-all/${props.j.id}/stop`, {}, { preserveScroll: true }); };
</script>

<template>
    <Head :title="`Undo All #${j.id}`" />

    <PageHeader :title="`Undo All #${j.id}`" :description="`Started by ${j.started_by}, ${j.started_at}`" :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Legacy Data Import', href: '/maintenance/legacy-import' }, { label: `Undo All #${j.id}` }]" />

    <Alert v-if="error" tone="danger" class="mb-4">{{ error }} <Button variant="outline" class="ml-2" @click="resume">Continue</Button></Alert>
    <Alert v-if="running" tone="info" class="mb-4">Undoing batch by batch. Keep this page open; if it closes, open it again to continue.</Alert>
    <Alert v-else-if="p.status !== 'running'" tone="success" class="mb-4">Finished: {{ p.status }}. {{ p.message }}</Alert>

    <Card title="Progress" class="mb-6">
        <div class="mb-2 h-3 max-w-xl overflow-hidden rounded bg-border"><div class="h-full bg-primary" :style="{ width: (p.total ? Math.floor((p.done * 100) / p.total) : 0) + '%' }"></div></div>
        <p class="text-sm">{{ num(p.done) }} of {{ num(p.total) }} batches · {{ num(p.complete) }} complete · {{ num(p.partial) }} partial · {{ num(p.blocked) }} blocked · {{ num(p.failed) }} failed</p>
        <Button v-if="p.status === 'running'" class="mt-3" variant="outline" @click="stop">Stop</Button>
    </Card>

    <Card v-if="j.attempts?.length" title="Batches">
        <table class="w-full text-sm"><thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">Batch</th><th class="p-2">Result</th><th class="p-2 text-right">Removed</th><th class="p-2 text-right">Kept</th><th class="p-2">Message</th></tr></thead>
            <tbody><tr v-for="a in j.attempts" :key="a.id" class="border-b border-border/50"><td class="p-2 font-mono">{{ a.batch_code }}</td><td class="p-2">{{ a.status }}</td><td class="p-2 text-right">{{ num(a.n_removed) }}</td><td class="p-2 text-right">{{ num(a.n_blocked) }}</td><td class="p-2">{{ a.message }}</td></tr></tbody></table>
    </Card>
</template>
