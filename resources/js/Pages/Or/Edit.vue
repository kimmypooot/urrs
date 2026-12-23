<script setup>
import { useForm } from '@inertiajs/vue3';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import ReceiptForm from '@/Components/Or/ReceiptForm.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** Edit an issued receipt: the form holds what was saved; the server re-checks every rule. */
const props = defineProps({
    or: { type: Object, required: true },
    funds: { type: Array, required: true },
    modes: { type: Array, required: true },
    signatories: { type: Array, required: true },
    banks: { type: Array, default: () => [] },
    payeeNames: { type: Array, default: () => [] },
    today: { type: String, default: null },
    reported: { type: Array, default: () => [] },
});

const form = useForm({
    or_no: props.or.or_no,
    or_date: props.or.or_date,
    fund_no: props.or.fund_no,
    payor: props.or.payor,
    col_off: props.or.col_off,
    trans_type: props.or.trans_type,
    chk_bank: props.or.chk_bank ?? '', chk_no: props.or.chk_no ?? '', chk_date: props.or.chk_date ?? '',
    mo_no: props.or.mo_no ?? '', mo_date: props.or.mo_date ?? '',
    lddap_no: props.or.lddap_no ?? '', lddap_date: props.or.lddap_date ?? '',
    eft_source: props.or.eft_source ?? '', eft_ref_no: props.or.eft_ref_no ?? '', eft_date: props.or.eft_date ?? '',
    items: props.or.items.map((i) => ({ ...i })),
    payees: [...props.or.payees],
});

// The server holds the save when a report already counts this receipt, or its new date or fund: ask, then send it again.
const save = (confirmed = false) =>
    form.transform((data) => (confirmed ? { ...data, confirm_reported: true } : data)).put(`/or/${props.or.id}`, {
        preserveScroll: true,
        preserveState: true,
        onError: async (errors) => {
            if (!errors.reported) return;
            form.clearErrors('reported');
            const ok = await confirm({
                title: 'Already reported. Save anyway?',
                text: `Already saved: ${errors.reported}. After this change they may no longer match the receipts, so check them and save or submit them again if needed. The Audit Log will record this.`,
                tone: 'warning',
                confirmText: 'Save anyway',
            });
            if (ok) save(true);
        },
    });
</script>

<template>
    <PageHeader
        :title="`Edit Official Receipt: ${or.or_no}`"
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Official Receipts', href: '/or' }, { label: `OR ${or.or_no}`, href: `/or/${or.id}` }, { label: 'Edit' }]"
    >
        <template #actions>
            <Button variant="outline" icon="arrowLeft" :href="`/or/${or.id}`">Back</Button>
            <Button type="submit" form="receipt-form" icon="check" :disabled="form.processing">Save changes</Button>
        </template>
    </PageHeader>

    <Alert v-if="reported.length" tone="warning" title="This receipt is already reported" class="mb-4">
        <ul class="list-disc pl-5"><li v-for="report in reported" :key="report">{{ report }}</li></ul>
        You can still change it, but these may no longer match.
    </Alert>

    <ReceiptForm :form="form" :funds="funds" :modes="modes" :signatories="signatories" :banks="banks" :payee-names="payeeNames" :today="today" @submit="save()" />
</template>
