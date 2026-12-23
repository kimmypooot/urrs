<script setup>
import SignedBy from '@/Components/Reports/SignedBy.vue';
import { signedBy } from '@/Utils/signedBy';
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import Combobox from '@cscro8/ui/Components/Forms/Combobox.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/**
 * Official Cash Book: per fund, every receipt line by date with a total for
 * each day and for the period. Print and Download open the paginated PDF.
 */
const props = defineProps({
    from: { type: String, required: true },
    to: { type: String, required: true },
    fundNo: { type: String, default: '' },
    fundOptions: { type: Array, required: true },
    book: { type: Array, required: true },
    officer: { type: Object, required: true },
    officeName: { type: String, default: '' },
    agency: { type: String, required: true },
    byOffice: { type: Boolean, default: false },
    generated: { type: Object, required: true },
});

const filter = ref({ from: props.from, to: props.to, fund: props.fundNo });
const options = computed(() => [{ value: '', label: 'All Funds' }, ...props.fundOptions.map((f) => ({ value: f.fund_no, label: `${f.fund_no} — ${f.fund_desc}` }))]);
const view = () => router.get('/reports/cashbook', { date_from: filter.value.from, date_to: filter.value.to, fund_no: filter.value.fund || undefined });

const query = () => {
    const q = new URLSearchParams({ date_from: props.from, date_to: props.to });
    if (props.fundNo) q.set('fund_no', props.fundNo);
    return q.toString() + signedBy();
};
const money = (n) => Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const shortDate = (iso) => (iso ? new Date(`${iso}T00:00:00`).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }).replace(/^(\w+)/, '$1.') : '');
const longDate = (iso) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: '2-digit', weekday: 'long' }).replace(/^(\w+), (.+)$/, '$2 ($1)');
</script>

<template>
    <PageHeader title="Official Cash Book" description="Every receipt line per fund, by date, with daily and period totals."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Reports' }, { label: 'Official Cash Book' }]">
        <template #actions>
            <template v-if="book.length">
                <Button variant="secondary" icon="printer" :href="`/reports/cashbook/pdf?${query()}`" external>Print</Button>
                <Button variant="outline" icon="documentText" :href="`/reports/cashbook/pdf?${query()}&download=1`" external>Download PDF</Button>
            </template>
        </template>
    </PageHeader>

    <SignedBy />

    <Card class="mb-4">
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="view">
            <div>
                <label for="from" class="mb-1 block text-xs font-medium text-text-muted">From</label>
                <DatePicker id="from" v-model="filter.from" type="date" required />
            </div>
            <div>
                <label for="to" class="mb-1 block text-xs font-medium text-text-muted">To</label>
                <DatePicker id="to" v-model="filter.to" type="date" required />
            </div>
            <div class="min-w-64">
                <label for="fund" class="mb-1 block text-xs font-medium text-text-muted">Fund</label>
                <Combobox id="fund" v-model="filter.fund" :options="options" />
            </div>
            <Button type="submit" icon="search">Generate</Button>
        </form>
    </Card>

    <Alert v-if="!book.length" tone="info">No records found for {{ longDate(from) }} to {{ longDate(to) }}.</Alert>

    <template v-else>
        <Card v-for="f in book" :key="f.fund_no" class="mb-4">
            <div class="text-center">
                <div class="text-xs italic text-text-muted">REPUBLIC OF THE PHILIPPINES</div>
                <h2 class="text-lg font-bold">OFFICIAL CASH BOOK</h2>
                <div class="text-sm">From {{ longDate(from) }} to {{ longDate(to) }}</div>
                <div class="text-sm">Agency : {{ agency }}</div>
            </div>
            <div class="my-3 flex justify-between gap-4 border-b border-border pb-2 text-sm">
                <div><strong>{{ officer.name }}</strong><div class="text-xs italic text-text-muted">(Name of officer)</div></div>
                <div class="text-center">{{ officer.designation }}<div class="text-xs italic text-text-muted">(Official designation)</div></div>
                <div class="text-right">{{ officeName }}<div class="text-xs italic text-text-muted">Printing: {{ fundNo ? `Fund ${fundNo}` : 'All Types of Funds' }}</div></div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-xs">
                    <thead>
                        <tr class="bg-surface-muted">
                            <th class="border border-border px-2 py-1">OR Date</th>
                            <th class="border border-border px-2 py-1">OR Number</th>
                            <th v-if="byOffice" class="border border-border px-2 py-1">Office</th>
                            <th class="border border-border px-2 py-1">Name of Debtor or Creditor</th>
                            <th class="border border-border px-2 py-1">Account Description</th>
                            <th class="border border-border px-2 py-1">{{ f.col_label }} Fund Debit</th>
                            <th class="border border-border px-2 py-1">{{ f.col_label }} Fund Credit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="(r, i) in f.rows" :key="i">
                            <tr v-if="r.type === 'item'">
                                <td class="whitespace-nowrap border border-border px-2 py-0.5">{{ shortDate(r.date) }}</td>
                                <td class="border border-border px-2 py-0.5">{{ r.or_no }}</td>
                                <td v-if="byOffice" class="border border-border px-2 py-0.5">{{ r.office }}</td>
                                <td class="border border-border px-2 py-0.5">{{ r.payor }}</td>
                                <td class="border border-border px-2 py-0.5">{{ r.desc }}</td>
                                <td class="border border-border px-2 py-0.5 text-right tabular-nums">{{ r.amount > 0 ? money(r.amount) : '' }}</td>
                                <td class="border border-border px-2 py-0.5" />
                            </tr>
                            <tr v-else :class="r.type === 'grandtotal' ? 'bg-success-bg font-bold text-success-fg' : 'bg-surface-muted font-semibold italic'">
                                <td :colspan="byOffice ? 5 : 4" class="border border-border px-2 py-1 text-right">{{ r.desc }}</td>
                                <td class="border border-border px-2 py-1 text-right tabular-nums">{{ money(r.amount) }}</td>
                                <td class="border border-border px-2 py-1" />
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </Card>
        <p class="mb-4 text-right text-xs text-text-muted">Generated by: <strong>{{ generated.by }}</strong> | Date &amp; Time: <strong>{{ generated.at }}</strong> | Use Print or Download PDF for the paginated version.</p>
    </template>
</template>
