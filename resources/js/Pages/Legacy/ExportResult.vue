<script setup>
import { Head } from '@inertiajs/vue3';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** The finished package: what is in it, its checksums, and how to add it to the legacy system. */
const props = defineProps({ exp: Object, files: Array, entries: Array, available: Boolean, zipName: String, keepDays: Number });
const money = (n) => Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
</script>

<template>
    <Head :title="`Export ${exp.export_code}`" />

    <PageHeader :title="`Export ${exp.export_code}`" :description="`${exp.period_from} to ${exp.period_to}`" :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Legacy System Export', href: '/maintenance/legacy-export' }, { label: exp.export_code }]">
        <template #actions><Button v-if="available" icon="download" :href="`/maintenance/legacy-export/download/${exp.export_code}`" external>Download {{ zipName }}</Button></template>
    </PageHeader>

    <Alert tone="success" class="mb-4">The files were made and checked: {{ exp.orrec_count }} OR records, {{ exp.ordet_count }} detail records, total ₱{{ money(exp.total_amount) }}.</Alert>
    <Alert v-if="!available" tone="warning" class="mb-4">The package is no longer on the server (kept {{ keepDays }} days). Generate the export again.</Alert>

    <div class="mb-6 grid gap-6 lg:grid-cols-2">
        <Card title="Files in the package">
            <table class="w-full text-sm"><thead><tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="p-2">File</th><th class="p-2 text-right">Records</th><th class="p-2">SHA-256</th></tr></thead>
                <tbody><tr v-for="f in files" :key="f.file_name" class="border-b border-border/50"><td class="p-2 font-mono">{{ f.file_name }}</td><td class="p-2 text-right">{{ f.record_count }}</td><td class="max-w-[14rem] break-all p-2 font-mono text-xs">{{ f.sha256 }}</td></tr></tbody></table>
            <p class="mt-2 text-xs text-text-muted">The ZIP also holds {{ entries.join(', ') }}.</p>
        </Card>
        <Card title="Adding it to the legacy system">
            <ol class="list-decimal space-y-1 pl-5 text-sm">
                <li>Back up the legacy data folder and close the legacy system on every PC.</li>
                <li>Unzip the package and copy the <code>URRS_IMPORT</code> folder into the legacy data folder.</li>
                <li>In Visual FoxPro run <code>CD</code> to the data folder, then <code>DO URRS_IMPORT\APPEND.PRG</code>.</li>
                <li>It refuses, and changes nothing, if any OR number is already there.</li>
                <li>Then run "Reindex all Data Files" in the legacy system and move <code>URRS_IMPORT</code> out of the data folder.</li>
            </ol>
        </Card>
    </div>
</template>
