<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** Undo All: every batch that still has receipts in URRS, one batch at a time, after typing a phrase. */
const props = defineProps({ all: Object, backup: Object, phrase: String });
const num = (v) => Number(v ?? 0).toLocaleString('en-PH');
const form = useForm({ confirm: false, phrase: '', plan_hash: props.all.hash });
const start = async () => {
    if (await confirm({ title: 'Undo all legacy imports', text: `Remove ${num(props.all.totals.remove)} receipts from URRS, batch by batch?`, tone: 'danger', confirmText: 'Start Undo All' })) form.post('/maintenance/legacy-import/undo-all');
};
</script>

<template>
    <Head title="Undo all legacy imports" />

    <PageHeader title="Undo all legacy imports" description="Preview. Nothing changes until you confirm below." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Legacy Data Import', href: '/maintenance/legacy-import' }, { label: 'Undo all' }]" />

    <Alert v-if="!all.plans.length" tone="info" class="mb-4">No import batch has receipts left in URRS.</Alert>
    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <Card><p class="text-xs text-text-muted">Receipts to remove</p><p class="text-xl font-semibold">{{ num(all.totals.remove) }}</p></Card>
        <Card><p class="text-xs text-text-muted">Lines to remove</p><p class="text-xl font-semibold">{{ num(all.totals.lines) }}</p></Card>
        <Card><p class="text-xs text-text-muted">Kept (changed or used)</p><p class="text-xl font-semibold">{{ num(all.totals.blocked) }}</p></Card>
        <Card><p class="text-xs text-text-muted">Untouched</p><p class="text-xl font-semibold">{{ num(all.totals.untouched) }}</p></Card>
    </div>

    <Card title="Batches" class="mb-6">
        <table class="w-full text-sm"><thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">Batch</th><th class="p-2">File</th><th class="p-2 text-right">Remove</th><th class="p-2 text-right">Lines</th><th class="p-2 text-right">Kept</th><th class="p-2">Verdict</th></tr></thead>
            <tbody><tr v-for="x in all.plans" :key="x.b.id" class="border-b border-border/50"><td class="p-2 font-mono">{{ x.b.batch_code }}</td><td class="p-2">{{ x.b.source_name }}</td><td class="p-2 text-right">{{ num(x.p.remove.length) }}</td><td class="p-2 text-right">{{ num(x.p.lines) }}</td><td class="p-2 text-right">{{ num(x.p.blocked.length) }}</td><td class="p-2">{{ x.p.eligible ? x.p.verdict : x.p.why }}</td></tr></tbody></table>
    </Card>

    <Card v-if="all.plans.length" title="Confirm" class="mb-6">
        <Alert v-if="!backup.ok" tone="danger" class="mb-3">{{ backup.message }}</Alert>
        <form class="max-w-xl space-y-3" @submit.prevent="start">
            <Checkbox id="c" v-model="form.confirm" label="I have read the preview. Undo every batch listed, one after another." />
            <TextInput id="phrase" v-model="form.phrase" :label="`Type ${phrase} to confirm`" autocomplete="off" />
            <Button type="submit" variant="danger" :disabled="!backup.ok || form.processing || !form.confirm || form.phrase !== phrase">Start Undo All</Button>
        </form>
    </Card>
</template>
