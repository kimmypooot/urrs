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
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/**
 * Report of Trust, Training and CFAG Fund Remittance. The Trust fund is laid
 * out as the previous system did: sections, groups, rows, a subtotal per band,
 * a total per section and a grand total, reconciled against the fund. Every
 * figure arrives computed; nothing here adds anything up. Print and Download
 * open the PDF.
 */
const props = defineProps({
    from: { type: String, required: true },
    to: { type: String, required: true },
    searched: { type: Boolean, default: false },
    hasData: { type: Boolean, required: true },
    report: { type: Object, required: true },
    agency: { type: String, required: true },
    signatories: { type: Object, required: true },
    generated: { type: Object, required: true },
});

const range = ref({ from: props.from, to: props.to });
const view = () => router.get('/reports/fund-remittance', { date_from: range.value.from, date_to: range.value.to });
const query = computed(() => new URLSearchParams({ date_from: props.from, date_to: props.to }) + signedBy());

const money = (n) => Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const longDate = (iso) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
const period = computed(() => `For the period from ${longDate(props.from)} to ${longDate(props.to)}`);
const alpha = (i) => String.fromCharCode(65 + i);

// Training and CFAG share one table; they differ in name, count heading and whether a lone group is labelled.
const funds = computed(() => [
    { key: 'training', name: 'TRAINING', count: 'TOTAL NO. OF PARTICIPANTS', labelAlone: false, data: props.report.training },
    { key: 'cfag', name: 'CFAG', count: 'COUNT', labelAlone: true, data: props.report.cfag },
].filter((f) => f.data.groups.length));
</script>

<template>
    <PageHeader title="Fund Remittance Report" description="Trust, Training and CFAG fund collections, as the remittance forms."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Reports' }, { label: 'Fund Remittance' }]">
        <template #actions>
            <template v-if="hasData">
                <Button variant="secondary" icon="printer" :href="`/reports/fund-remittance/pdf?${query}`" external>Print</Button>
                <Button variant="outline" icon="documentText" :href="`/reports/fund-remittance/pdf?${query}&download=1`" external>Download PDF</Button>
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

    <Alert v-if="searched && !hasData" tone="info" class="mb-4">No records found for the selected date range.</Alert>

    <div v-if="hasData" class="frr-screen">
        <!-- Trust fund -->
        <div v-if="report.trust.sections.length" class="frr-fund">
            <p class="frr-hdr-rp">REPUBLIC OF THE PHILIPPINES</p>
            <div class="frr-title">REPORT OF [TRUST] FUND REMITTANCE</div>
            <div class="frr-sub">{{ agency }}</div>
            <div class="frr-sub">{{ period }}</div>

            <table class="frr-table">
                <thead>
                    <tr><th class="td-desc">NATURE OF COLLECTION</th><th class="td-appl">TOTAL NO. OF APPLICANTS</th><th class="td-rate">RATE</th><th class="td-total">TOTAL</th></tr>
                </thead>
                <tbody>
                    <template v-for="(section, si) in report.trust.sections" :key="section.label">
                        <tr class="frr-l1"><td colspan="4">{{ alpha(si) }}. {{ section.label }}</td></tr>
                        <template v-for="band in section.bands" :key="band.label">
                            <template v-for="group in band.groups" :key="group.label">
                                <tr v-if="!band.suppress_heading" class="frr-l2"><td colspan="4">{{ group.label }}</td></tr>
                                <tr v-for="(row, i) in group.rows" :key="`${group.label}-${i}`" class="frr-l3">
                                    <td class="td-desc">{{ row.label }}</td>
                                    <td class="td-appl">{{ row.count !== null ? row.count.toLocaleString('en-US') : '' }}</td>
                                    <td class="td-rate">{{ row.rate > 0 ? money(row.rate) : '' }}</td>
                                    <td class="td-total">{{ money(row.total) }}</td>
                                </tr>
                            </template>
                            <tr class="frr-l4"><td class="td-desc" colspan="3" style="text-align:right">SUBTOTAL — {{ band.label }}</td><td class="td-total">{{ money(band.subtotal) }}</td></tr>
                        </template>
                        <tr v-if="!section.suppress_total" class="frr-l5"><td class="td-desc" colspan="3" style="text-align:right">TOTAL — {{ section.label }}</td><td class="td-total">{{ money(section.total) }}</td></tr>
                    </template>
                    <tr class="frr-l6"><td class="td-desc" colspan="3" style="text-align:right">GRAND TOTAL [TRUST]</td><td class="td-total">{{ money(report.trust.grand) }}</td></tr>
                    <tr v-if="!report.trust.reconciled" class="frr-variance">
                        <td colspan="4">
                            RECONCILIATION VARIANCE: classified collections total {{ money(report.trust.grand) }}, but Trust Fund collections for this period total {{ money(report.trust.expected) }}
                            (difference {{ money(report.trust.variance) }}). Some collections may have an account code that is missing from Account Code Maintenance. Please report this before submitting the report.
                        </td>
                    </tr>
                </tbody>
            </table>
            <div class="frr-sig-block">
                <div class="frr-sig"><small>Prepared by:</small><strong>{{ signatories.prepared.name }}</strong><small>{{ signatories.prepared.designation }}</small></div>
                <div class="frr-sig"><small>Certified correct:</small><strong>{{ signatories.approved.name }}</strong><small>{{ signatories.approved.designation }}</small></div>
            </div>
            <div class="frr-footer">Generated by: {{ generated.by }} &nbsp;|&nbsp; {{ generated.at }}</div>
        </div>

        <!-- Training and CFAG -->
        <div v-for="fund in funds" :key="fund.key" class="frr-fund">
            <p class="frr-hdr-rp">REPUBLIC OF THE PHILIPPINES</p>
            <div class="frr-title">REPORT OF [{{ fund.name }}] FUND REMITTANCE</div>
            <div class="frr-sub">{{ agency }}</div>
            <div class="frr-sub">{{ period }}</div>

            <table class="frr-table">
                <thead>
                    <tr><th class="td-desc">NATURE OF COLLECTION</th><th class="td-appl">{{ fund.count }}</th><th class="td-rate">RATE</th><th class="td-total">TOTAL</th></tr>
                </thead>
                <tbody>
                    <template v-for="group in fund.data.groups" :key="group.label">
                        <tr v-if="fund.labelAlone || fund.data.groups.length > 1" class="frr-cat"><td colspan="4">{{ group.label }}</td></tr>
                        <tr v-for="(row, i) in group.rows" :key="`${group.label}-${i}`">
                            <td class="td-desc">{{ row.label }}</td>
                            <td class="td-appl">{{ row.count !== null ? row.count.toLocaleString('en-US') : '' }}</td>
                            <td class="td-rate">{{ row.rate > 0 ? money(row.rate) : '' }}</td>
                            <td class="td-total">{{ money(row.total) }}</td>
                        </tr>
                    </template>
                    <tr class="frr-grand"><td class="td-desc" colspan="3" style="text-align:right">GRAND TOTAL [{{ fund.name }}]</td><td class="td-total">{{ money(fund.data.total) }}</td></tr>
                </tbody>
            </table>
            <div class="frr-sig-block">
                <div class="frr-sig"><small>Prepared by:</small><strong>{{ signatories.prepared.name }}</strong><small>{{ signatories.prepared.designation }}</small></div>
                <div class="frr-sig"><small>Certified correct:</small><strong>{{ signatories.approved.name }}</strong><small>{{ signatories.approved.designation }}</small></div>
            </div>
            <div class="frr-footer">Generated by: {{ generated.by }} &nbsp;|&nbsp; {{ generated.at }}</div>
        </div>
    </div>
</template>
