<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useReportPrint } from '@/Composables/useReportPrint';

defineOptions({ layout: AppLayout });

/**
 * Daily Collection: every receipt issued on a date, grouped, with the day's
 * total and the remarks recorded for it. Prints from the browser (A4 portrait).
 * Cancelled receipts are listed, marked, and not counted in the total.
 */
const props = defineProps({
    date: { type: String, required: true },
    searched: { type: Boolean, default: false },
    report: { type: Object, required: true },
    agency: { type: String, required: true },
    generated: { type: Object, required: true },
});

const { print } = useReportPrint('A4 portrait', '1in 10mm');

const day = ref(props.date);
const view = () => router.get('/reports/daily', { date: day.value }, { preserveScroll: true });

const money = (n) => Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const longDate = (iso) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: '2-digit', weekday: 'long' }).replace(/^(\w+), (.+)$/, '$2 ($1)');
</script>

<template>
    <PageHeader title="Daily Collection Report" description="All receipts issued on a date, grouped, with the day's total."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Reports' }, { label: 'Daily Collection' }]">
        <template #actions>
            <Button v-if="report.receipts.length" icon="printer" @click="print">Print</Button>
        </template>
    </PageHeader>

    <Card class="mb-4">
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="view">
            <div>
                <label for="report-date" class="mb-1 block text-xs font-medium text-text-muted">Date</label>
                <DatePicker id="report-date" v-model="day" type="date" required />
            </div>
            <Button type="submit" icon="search">View</Button>
        </form>
    </Card>

    <Alert v-if="searched && !report.receipts.length" tone="info" class="mb-4">No collections for {{ longDate(date) }}.</Alert>

    <div v-if="report.receipts.length" id="report-output" class="rpt rpt-daily rounded-md bg-white p-4 print:p-0">
        <div class="rpt-title">DAILY COLLECTION REPORT</div>
        <div class="rpt-sub">{{ longDate(date) }}</div>
        <div class="rpt-sub">Agency : {{ agency }}</div>
        <br>
        <table class="rpt-table">
            <thead>
                <tr>
                    <th style="width:72px">OR No.</th>
                    <th v-if="report.by_office" style="width:52px">Office</th>
                    <th>Payor</th>
                    <th style="width:40px">Fund</th>
                    <th>Nature of Collection</th>
                    <th style="width:52px">Payment</th>
                    <th style="width:72px;text-align:right">Amount</th>
                    <th style="width:58px;text-align:center">Status</th>
                </tr>
            </thead>
            <tbody>
                <template v-for="r in report.receipts" :key="r.id">
                    <tr v-for="(line, i) in r.lines" :key="`${r.id}-${i}`" :style="r.cancelled ? 'background:#fff0f0' : ''">
                        <template v-if="i === 0">
                            <td :rowspan="r.lines.length" style="font-weight:bold">{{ r.or_no }}</td>
                            <td v-if="report.by_office" :rowspan="r.lines.length">{{ r.office }}</td>
                            <td :rowspan="r.lines.length">{{ r.payor }}</td>
                            <td :rowspan="r.lines.length" style="text-align:center">{{ r.fund_no }}</td>
                        </template>
                        <td>{{ line.nature }}</td>
                        <td v-if="i === 0" :rowspan="r.lines.length">{{ r.payment }}</td>
                        <td style="text-align:right">{{ money(line.amount) }}</td>
                        <td v-if="i === 0" :rowspan="r.lines.length" style="text-align:center">
                            <strong v-if="r.cancelled" style="color:#c00">CANCELLED</strong>
                            <template v-else>Active</template>
                        </td>
                    </tr>
                </template>
            </tbody>
            <tfoot>
                <tr style="background:#f0f0f0;font-weight:bold">
                    <td :colspan="report.by_office ? 6 : 5" style="text-align:right">GRAND TOTAL</td>
                    <td style="text-align:right">{{ money(report.total) }}</td>
                    <td />
                </tr>
            </tfoot>
        </table>
        <template v-if="report.remarks.length">
            <div class="rpt-rem-h">REMARKS</div>
            <div v-for="c in report.remarks" :key="c.fund_no + c.office" class="rpt-rem"><b>Fund {{ c.fund_no }}<template v-if="c.fund_desc"> — {{ c.fund_desc }}</template><template v-if="c.office"> ({{ c.office }})</template></b>{{ c.remark }}<template v-for="note in c.deposit_notes" :key="note">{{ '\n' }}Deposit note: {{ note }}</template></div>
        </template>
        <div class="rpt-footer">Generated by: <strong>{{ generated.by }}</strong> &nbsp;|&nbsp; Date &amp; Time: <strong>{{ generated.at }}</strong></div>
    </div>

    <Card v-else-if="report.remarks.length" title="Remarks recorded for this date">
        <div v-for="c in report.remarks" :key="c.fund_no + c.office" class="mb-2 whitespace-pre-wrap break-words text-sm">
            <strong>Fund {{ c.fund_no }}<template v-if="c.fund_desc"> — {{ c.fund_desc }}</template><template v-if="c.office"> ({{ c.office }})</template></strong>{{ '\n' }}{{ c.remark }}<template v-for="note in c.deposit_notes" :key="note">{{ '\n' }}Deposit note: {{ note }}</template>
        </div>
    </Card>

</template>
