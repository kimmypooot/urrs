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

/** Undo preview for one batch: exactly what would be removed and what would be kept, then the confirmation. */
const props = defineProps({ b: Object, plan: Object, backup: Object, attempts: Array, blocks: Object, warnings: Object });
const num = (v) => Number(v ?? 0).toLocaleString('en-PH');
const base = `/maintenance/legacy-import/${props.b.id}`;
const form = useForm({ confirm: false, confirm_code: '', plan_hash: props.plan.hash });
const canUndo = props.plan.eligible && props.plan.verdict !== 'nothing' && props.backup.ok;
const submit = async () => {
    if (await confirm({ title: 'Undo this import', text: `Remove ${num(props.plan.remove.length)} receipts and ${num(props.plan.lines)} lines of batch ${props.b.batch_code} from URRS?`, tone: 'danger', confirmText: 'Undo the import' })) form.post(`${base}/undo`);
};
const verdict = { complete: 'Every receipt can be removed.', partial: 'Some receipts can be removed; the others will be kept and listed.', blocked: 'Nothing can be removed: every receipt was changed or used since the import.', nothing: 'Nothing is left in URRS to undo.' };
</script>

<template>
    <Head :title="`Undo ${b.batch_code}`" />

    <PageHeader :title="`Undo ${b.batch_code}`" description="Preview. Nothing changes until you confirm below." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Legacy Data Import', href: '/maintenance/legacy-import' }, { label: b.batch_code, href: base }, { label: 'Undo' }]" />

    <Alert v-if="!plan.eligible" tone="danger" class="mb-4">{{ plan.why }}</Alert>
    <Alert v-else :tone="plan.verdict === 'complete' ? 'success' : 'warning'" class="mb-4">{{ verdict[plan.verdict] }}</Alert>

    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <Card><p class="text-xs text-text-muted">Receipts to remove</p><p class="text-xl font-semibold">{{ num(plan.remove.length) }}</p></Card>
        <Card><p class="text-xs text-text-muted">Lines to remove</p><p class="text-xl font-semibold">{{ num(plan.lines) }}</p></Card>
        <Card><p class="text-xs text-text-muted">Kept (changed or used)</p><p class="text-xl font-semibold">{{ num(plan.blocked.length) }}</p></Card>
        <Card><p class="text-xs text-text-muted">Already gone</p><p class="text-xl font-semibold">{{ num(plan.missing.length) }}</p></Card>
    </div>

    <Card v-if="plan.blocked.length" title="Receipts that will be kept" class="mb-6">
        <ul class="mb-2 list-disc pl-5 text-sm"><li v-for="(n, code) in plan.block_counts" :key="code">{{ num(n) }}: {{ blocks[code] ?? code }}</li></ul>
        <details class="text-xs"><summary class="cursor-pointer">List the receipts</summary><ul class="mt-1"><li v-for="x in plan.blocked.slice(0, 200)" :key="x.m"><span class="font-mono">{{ x.or }}</span>: {{ x.why.map((c) => blocks[c] ?? c).join('; ') }}</li></ul><p v-if="plan.blocked.length > 200" class="text-text-muted">…and {{ num(plan.blocked.length - 200) }} more.</p></details>
    </Card>

    <Alert v-for="w in plan.warnings" :key="w.code" tone="warning" class="mb-3"><strong>{{ num(w.n) }}:</strong> {{ warnings[w.code] ?? w.code }}</Alert>

    <Card title="Confirm" class="mb-6">
        <Alert v-if="!backup.ok" tone="danger" class="mb-3">{{ backup.message }}</Alert>
        <form class="max-w-xl space-y-3" @submit.prevent="submit">
            <Checkbox id="c" v-model="form.confirm" label="I have read the preview. Remove the receipts listed above from URRS." />
            <TextInput id="code" v-model="form.confirm_code" :label="`Type the batch code (${b.batch_code}) to confirm`" autocomplete="off" />
            <Button type="submit" variant="danger" :disabled="!canUndo || form.processing || !form.confirm || form.confirm_code !== b.batch_code">Undo the import</Button>
        </form>
    </Card>

    <Card v-if="attempts.length" title="Earlier attempts">
        <ul class="text-sm"><li v-for="a in attempts" :key="a.id">{{ a.started_at }} · {{ a.started_by }} · {{ a.status }} · {{ a.message }}</li></ul>
    </Card>
</template>
