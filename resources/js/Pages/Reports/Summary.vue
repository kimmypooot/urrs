<script setup>
import SignedBy from '@/Components/Reports/SignedBy.vue';
import { signedBy } from '@/Utils/signedBy';
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/**
 * Summary Report of Collection for a period: per fund, the total under each
 * account code and description. Print and Download open the PDF, which has one
 * fund per page with the signatories.
 */
const props = defineProps({
    from: { type: String, required: true },
    to: { type: String, required: true },
    funds: { type: Array, required: true },
    agency: { type: String, required: true },
    grand: { type: Number, required: true },
    signatories: { type: Object, required: true },
    generated: { type: Object, required: true },
});

const range = ref({ from: props.from, to: props.to });
const view = () => router.get('/reports/summary', { date_from: range.value.from, date_to: range.value.to });

const query = () => new URLSearchParams({ date_from: props.from, date_to: props.to }) + signedBy();
const money = (n) => Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const longDate = (iso) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: '2-digit', weekday: 'long' }).replace(/^(\w+), (.+)$/, '$2 ($1)');
</script>

<template>
    <PageHeader title="Summary Collection" description="What was collected per fund, by account code and description."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Reports' }, { label: 'Summary Collection' }]">
        <template #actions>
            <template v-if="funds.length">
                <Button variant="secondary" icon="printer" :href="`/reports/summary/pdf?${query()}`" external>Print</Button>
                <Button variant="outline" icon="documentText" :href="`/reports/summary/pdf?${query()}&download=1`" external>Download PDF</Button>
            </template>
        </template>
    </PageHeader>

    <SignedBy />

    <Card class="mb-4">
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="view">
            <div>
                <label for="from" class="mb-1 block text-xs font-medium text-text-muted">From</label>
                <DatePicker id="from" v-model="range.from" type="date" required />
            </div>
            <div>
                <label for="to" class="mb-1 block text-xs font-medium text-text-muted">To</label>
                <DatePicker id="to" v-model="range.to" type="date" required />
            </div>
            <Button type="submit" icon="search">Generate</Button>
        </form>
    </Card>

    <Alert v-if="!funds.length" tone="info">No records found for {{ longDate(from) }} to {{ longDate(to) }}.</Alert>

    <template v-else>
        <Card v-for="f in funds" :key="f.fund_no" class="mb-4">
            <div class="text-center">
                <div class="text-xs italic text-text-muted">REPUBLIC OF THE PHILIPPINES</div>
                <h2 class="text-lg font-bold">SUMMARY REPORT OF COLLECTION</h2>
                <div class="text-sm">From {{ longDate(from) }} to {{ longDate(to) }}</div>
                <div class="mb-3 text-sm">Agency : {{ agency }}</div>
            </div>
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="bg-surface-muted">
                        <th class="w-32 border border-border px-2 py-1">Account Code</th>
                        <th class="border border-border px-2 py-1">Account Description</th>
                        <th class="w-40 border border-border px-2 py-1">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td colspan="3" class="border border-border bg-info-bg px-2 py-1 font-semibold">Type of Fund: {{ f.fund_desc }}</td></tr>
                    <tr v-for="(c, i) in f.codes" :key="i">
                        <td class="border border-border px-2 py-0.5">{{ c.code }}</td>
                        <td class="border border-border px-2 py-0.5">{{ c.description }}</td>
                        <td class="border border-border px-2 py-0.5 text-right tabular-nums">{{ money(c.amount) }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="bg-surface-muted font-bold">
                        <td colspan="2" class="border border-border px-2 py-1 text-right">Fund Total</td>
                        <td class="border border-border px-2 py-1 text-right tabular-nums">{{ money(f.total) }}</td>
                    </tr>
                </tfoot>
            </table>
            <div class="mt-4 grid grid-cols-2 gap-4 text-center text-sm">
                <div><strong>{{ signatories.prepared.name }}</strong><div class="text-text-muted">{{ signatories.prepared.designation }}</div></div>
                <div><strong>{{ signatories.approved.name }}</strong><div class="text-text-muted">{{ signatories.approved.designation }}</div></div>
            </div>
        </Card>

        <Card title="Grand Total Summary" class="mb-4">
            <table class="w-full border-collapse text-sm">
                <thead><tr class="bg-surface-muted"><th class="border border-border px-2 py-1 text-left">Fund</th><th class="w-40 border border-border px-2 py-1">Total Amount</th></tr></thead>
                <tbody>
                    <tr v-for="f in funds" :key="f.fund_no">
                        <td class="border border-border px-2 py-0.5">{{ f.fund_no }} — {{ f.fund_desc }}</td>
                        <td class="border border-border px-2 py-0.5 text-right tabular-nums">{{ money(f.total) }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="bg-surface-muted font-bold">
                        <td class="border border-border px-2 py-1 text-right">Grand Total</td>
                        <td class="border border-border px-2 py-1 text-right tabular-nums">{{ money(grand) }}</td>
                    </tr>
                </tfoot>
            </table>
            <p class="mt-2 text-right text-xs text-text-muted">Generated by: <strong>{{ generated.by }}</strong> | Date &amp; Time: <strong>{{ generated.at }}</strong></p>
        </Card>
    </template>
</template>
