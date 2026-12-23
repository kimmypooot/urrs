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
 * Report of Collection for a period: one row per receipt line, one column per
 * fund. The screen shows it as one continuous table; Print and Download open
 * the paginated PDF, which also carries the certification.
 */
const props = defineProps({
    from: { type: String, required: true },
    to: { type: String, required: true },
    searched: { type: Boolean, default: false },
    funds: { type: Array, required: true },
    rows: { type: Array, required: true },
    grand: { type: Object, required: true },
    byOffice: { type: Boolean, default: false },
    agency: { type: String, required: true },
    generated: { type: Object, required: true },
});

const range = ref({ from: props.from, to: props.to });
const view = () => router.get('/reports/collection', { date_from: range.value.from, date_to: range.value.to });

const query = () => new URLSearchParams({ date_from: props.from, date_to: props.to }) + signedBy();
const money = (n) => Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const dayLabel = (iso) => (iso ? new Date(`${iso}T00:00:00`).toLocaleDateString('en-US', { month: 'long', day: 'numeric' }) : '');
const longDate = (iso) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: '2-digit', weekday: 'long' }).replace(/^(\w+), (.+)$/, '$2 ($1)');
</script>

<template>
    <PageHeader title="Detailed Collection" description="Every receipt line in a period, one column per fund."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Reports' }, { label: 'Detailed Collection' }]">
        <template #actions>
            <template v-if="rows.length">
                <Button variant="secondary" icon="printer" :href="`/reports/collection/pdf?${query()}`" external>Print</Button>
                <Button variant="outline" icon="documentText" :href="`/reports/collection/pdf?${query()}&download=1`" external>Download PDF</Button>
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

    <Alert v-if="!rows.length" tone="info">No records found for {{ longDate(from) }} to {{ longDate(to) }}.</Alert>

    <Card v-else>
        <div class="text-center">
            <div class="text-xs italic text-text-muted">REPUBLIC OF THE PHILIPPINES</div>
            <h2 class="text-lg font-bold">REPORT OF COLLECTION</h2>
            <div class="text-sm">From {{ longDate(from) }} to {{ longDate(to) }}</div>
            <div class="mb-3 text-sm">Agency : {{ agency }}</div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-xs">
                <thead>
                    <tr class="bg-surface-muted">
                        <th class="border border-border px-2 py-1">OR Date</th>
                        <th class="border border-border px-2 py-1">OR Number</th>
                        <th v-if="byOffice" class="border border-border px-2 py-1">Office</th>
                        <th class="border border-border px-2 py-1">Payee</th>
                        <th class="border border-border px-2 py-1">Total Amount</th>
                        <th class="border border-border px-2 py-1">Account Code</th>
                        <th v-for="f in funds" :key="f.fund_no" class="border border-border px-2 py-1">{{ f.fund_desc }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(r, i) in rows" :key="i">
                        <td class="whitespace-nowrap border border-border px-2 py-0.5">{{ dayLabel(r.date) }}</td>
                        <td class="border border-border px-2 py-0.5">{{ r.or_no }}</td>
                        <td v-if="byOffice" class="border border-border px-2 py-0.5">{{ r.office }}</td>
                        <td class="border border-border px-2 py-0.5">{{ r.payor }}</td>
                        <td class="border border-border px-2 py-0.5 text-right tabular-nums">{{ r.total !== null ? money(r.total) : '' }}</td>
                        <td class="border border-border px-2 py-0.5 text-center">{{ r.code }}</td>
                        <td v-for="f in funds" :key="f.fund_no" class="border border-border px-2 py-0.5 text-right tabular-nums">
                            {{ r.fund_no === f.fund_no && r.amount > 0 ? money(r.amount) : '' }}
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="bg-surface-muted font-bold">
                        <td :colspan="byOffice ? 5 : 4" class="border border-border px-2 py-1 text-right">Grand Total</td>
                        <td class="border border-border" />
                        <td v-for="f in funds" :key="f.fund_no" class="border border-border px-2 py-1 text-right tabular-nums">{{ grand[f.fund_no] > 0 ? money(grand[f.fund_no]) : '' }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <p class="mt-2 text-right text-xs text-text-muted">
            Generated by: <strong>{{ generated.by }}</strong> | Date &amp; Time: <strong>{{ generated.at }}</strong>
            | Use Print or Download PDF for the paginated version with the certification.
        </p>
    </Card>
</template>
