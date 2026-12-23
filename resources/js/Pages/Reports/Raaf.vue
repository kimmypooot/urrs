<script setup>
import { computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import Combobox from '@cscro8/ui/Components/Forms/Combobox.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import SaveOfficeNotice from '@/Components/SaveOfficeNotice.vue';
import { useSaveOffice } from '@/Composables/useSaveOffice';
import { useAuthorization } from '@/Composables/useAuthorization';

defineOptions({ layout: AppLayout });

const { can } = useAuthorization();
const { mustChoose, withOffice } = useSaveOffice();

/**
 * Report of Accountability for Accountable Forms. The booklet table and the
 * collections-and-deposits summary arrive computed; what is chosen here, the
 * certifying director, the preparer and the remarks, is saved for the period.
 * Download PDF opens the report as it is saved.
 */
const props = defineProps({
    from: { type: String, required: true },
    to: { type: String, required: true },
    saved: { type: Boolean, default: false },
    booklets: { type: Array, required: true },
    summary: { type: Object, required: true },
    signatories: { type: Array, required: true },
    form: { type: Object, required: true },
    agency: { type: String, required: true },
});

const form = useForm({ date_from: props.from, date_to: props.to, director_id: props.form.director_id ?? '', preparer_id: props.form.preparer_id ?? '', remarks: props.form.remarks ?? '' });

const apply = () => router.get('/reports/raaf', { date_from: form.date_from, date_to: form.date_to });
const save = () => form.transform(withOffice).post('/reports/raaf', { preserveScroll: true });

const options = (placeholder) => [{ value: '', label: placeholder }, ...props.signatories.map((s) => ({ value: s.id, label: `${s.signat_name} — ${s.designation}` }))];
const person = (id) => props.signatories.find((s) => s.id === Number(props.form[id]));
const director = computed(() => person('director_id'));
const preparer = computed(() => person('preparer_id'));

const pdf = computed(() => `/reports/raaf/pdf?${new URLSearchParams({ date_from: props.from, date_to: props.to })}`);
const num = (v) => (v > 0 ? v : '');
const money = (n, dash = true) => (dash && n < 0.005 ? '-' : Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
const longDate = (iso, opts) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-US', opts);
const GROUPS = ['beg', 'rec', 'iss', 'end'];
</script>

<template>
    <PageHeader title="Accountable Forms" description="How the receipt booklets moved in the period, and collections against deposits."
        :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Reports' }, { label: 'Accountable Forms (RAAF)' }]">
        <template #actions>
            <Button variant="outline" icon="documentText" :href="pdf" external>Download PDF</Button>
        </template>
    </PageHeader>

    <Card class="mb-4">
        <form @submit.prevent="save">
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="from" class="mb-1 block text-xs font-medium text-text-muted">Period — From</label>
                    <DatePicker id="from" v-model="form.date_from" type="date" required />
                </div>
                <div>
                    <label for="to" class="mb-1 block text-xs font-medium text-text-muted">Period — To</label>
                    <DatePicker id="to" v-model="form.date_to" type="date" required />
                </div>
                <Button type="button" icon="search" @click="apply">Apply Period</Button>
                <Badge v-if="saved" tone="success">Saved</Badge>
            </div>

            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <div>
                    <label for="director" class="mb-1 block text-xs font-medium text-text-muted">Director (Certifying)</label>
                    <Combobox id="director" v-model="form.director_id" :options="options('— Select Director —')" />
                </div>
                <div>
                    <label for="preparer" class="mb-1 block text-xs font-medium text-text-muted">Prepared By (Verifier / Cashier)</label>
                    <Combobox id="preparer" v-model="form.preparer_id" :options="options('— Select Preparer —')" />
                </div>
            </div>
            <div class="mt-4">
                <label for="remarks" class="mb-1 block text-xs font-medium text-text-muted">Remarks (saved with this period)</label>
                <Textarea id="remarks" v-model="form.remarks" :rows="2" maxlength="5000" placeholder="Optional notes about this report..." />
            </div>
            <SaveOfficeNotice v-if="can('reports.save')" class="mt-4" />
            <div v-if="can('reports.save')" class="mt-4 text-right">
                <Button type="submit" variant="success" icon="check" :loading="form.processing" :disabled="mustChoose">Save Report Details</Button>
            </div>
        </form>
    </Card>

    <div class="raaf-preview">
        <div class="title">REPORT OF ACCOUNTABILITY FOR ACCOUNTABLE FORMS</div>
        <div class="agency">{{ agency }}</div>
        <div class="agency" style="font-size:10px">Agency</div>
        <div class="period">From {{ longDate(from, { month: 'long', day: 'numeric' }) }} – {{ longDate(to, { year: 'numeric', month: 'long', day: 'numeric' }) }}</div>

        <table class="rb">
            <thead>
                <tr>
                    <th rowspan="3" style="width:22%">Name of Form &amp; No.</th>
                    <th colspan="3">Beginning Balance</th><th colspan="3">Receipt</th><th colspan="3">Issued</th><th colspan="3">Ending Balance</th>
                </tr>
                <tr>
                    <template v-for="g in GROUPS" :key="g"><th rowspan="2">Qty.</th><th colspan="2">Inclusive Serial Nos.</th></template>
                </tr>
                <tr><template v-for="g in GROUPS" :key="g"><th>From</th><th>To</th></template></tr>
            </thead>
            <tbody>
                <tr v-if="!booklets.length"><td colspan="13" class="empty" style="padding:8px">No booklet activity recorded for this period.</td></tr>
                <tr v-for="b in booklets" :key="b.range_id">
                    <td class="lf">Accountable Form (Official Receipt)</td>
                    <template v-for="g in GROUPS" :key="g">
                        <td class="rt">{{ num(b[`${g}_qty`]) }}</td><td>{{ b[`${g}_from`] ?? '' }}</td><td>{{ b[`${g}_to`] ?? '' }}</td>
                    </template>
                </tr>
            </tbody>
        </table>

        <div class="sec-label">Summary: Collections and Deposits by Fund</div>
        <table class="rb" style="margin-top:0">
            <thead>
                <tr><th rowspan="2" style="width:22%">Fund</th><th rowspan="2" style="width:14%">Total Collections</th><th colspan="5">Deposits</th></tr>
                <tr><th>Cash</th><th>Check</th><th>EFT</th><th>LDDAP</th><th>Total</th></tr>
            </thead>
            <tbody>
                <tr v-for="r in summary.rows" :key="r.fund_no">
                    <td class="lf">{{ r.fund_no }}: {{ r.fund_desc }}</td>
                    <td v-for="k in ['total_collections', 'dep_cash', 'dep_check', 'dep_eft', 'dep_lddap', 'dep_total']" :key="k" class="rt">{{ money(r[k]) }}</td>
                </tr>
                <tr class="grand-row">
                    <td class="lf">GRAND TOTAL (all funds)</td>
                    <td class="rt">{{ money(summary.total.total_collections, false) }}</td>
                    <td v-for="k in ['dep_cash', 'dep_check', 'dep_eft', 'dep_lddap']" :key="k" class="rt">{{ money(summary.total[k]) }}</td>
                    <td class="rt">{{ money(summary.total.dep_total, false) }}</td>
                </tr>
            </tbody>
        </table>

        <div class="sec-label" style="margin-top:8px">Remarks</div>
        <div class="remarks-box"><template v-if="props.form.remarks">{{ props.form.remarks }}</template><span v-else class="empty">(none)</span></div>

        <div class="signatory-grid">
            <div class="signatory-box">
                <div class="label">CERTIFICATION:</div>
                <div class="intro">I hereby certify that the foregoing report of collections and accountability for accountable forms is true and correct.</div>
                <div class="name">{{ director ? director.signat_name : '_____________________' }}</div>
                <div class="role">{{ director ? director.designation : 'Director' }}</div>
            </div>
            <div class="signatory-box">
                <div class="label">VERIFICATION AND ACKNOWLEDGEMENT:</div>
                <div class="intro">I hereby certify that the foregoing report of collections has been verified and I acknowledged receipt of __________.</div>
                <div class="name">{{ preparer ? preparer.signat_name : '_____________________' }}</div>
                <div class="role">{{ preparer ? preparer.designation : 'Preparer' }}</div>
            </div>
        </div>
    </div>
</template>
