<script setup>
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Combobox from '@cscro8/ui/Components/Forms/Combobox.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** Shown in place of a report each office makes for itself, until one office is chosen. */
defineProps({ title: { type: String, required: true } });

const offices = computed(() => usePage().props.officeView?.offices ?? []);
const choose = (id) => id && router.post('/office-view', { office_id: id }, { preserveState: false });
</script>

<template>
    <PageHeader :title="title" description="Each office makes this report for its own collections."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Reports' }, { label: title }]" />

    <Alert tone="info" class="mb-4">All offices are shown. This report is for one office at a time, so choose an office to open it.</Alert>

    <Card>
        <div class="max-w-md">
            <label for="report-office" class="mb-1 block text-xs font-medium text-text-muted">Office</label>
            <Combobox id="report-office" model-value="" :options="offices" placeholder="Choose an office" @update:model-value="choose" />
        </div>
    </Card>
</template>
