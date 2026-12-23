<script setup>
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import DatePicker from '@cscro8/ui/Components/Forms/DatePicker.vue';
import Switch from '@cscro8/ui/Components/Forms/Switch.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** System settings: the agency name is the region's, the rest belong to one office. Each is checked again by the server. */
const props = defineProps({
    values: { type: Object, required: true },
    /** Whose settings these are; null for an administrator with no office who has not picked one. */
    office: { type: Object, default: null },
});

const form = useForm({ ...props.values, legacy_cutoff_date: props.values.legacy_cutoff_date ?? '' });
const today = new Date().toISOString().slice(0, 10);

const nextDay = (iso) => new Date(Date.parse(iso + 'T00:00:00Z') + 86400000).toISOString().slice(0, 10);
const cutoffNote = computed(() => (form.legacy_cutoff_date ? `Exports may start on ${nextDay(form.legacy_cutoff_date)} or later.` : 'Not set: the Legacy System Export will not run.'));

const submit = async () => {
    const saved = props.values.legacy_cutoff_date || '';
    const now = form.legacy_cutoff_date || '';
    // Moving a saved cutoff changes which receipts may be sent to the legacy system, so it is confirmed first.
    if (saved && now !== saved) {
        const ok = await confirm({
            title: 'Change the Legacy Cutoff Date?',
            text: `The Legacy Cutoff Date changes from ${saved} to ${now || 'not set'}. ${now === '' ? 'The Legacy System Export will not run until a date is set again.' : now < saved ? `Periods from the day after ${now} can then be exported. Check that the legacy system holds no receipts of its own after that day, or they would be filed there twice.` : `Periods up to ${now} can no longer be exported.`}`,
            confirmText: 'Change the date',
            cancelText: `Keep ${saved}`,
            tone: 'danger',
        });
        if (!ok) return (form.legacy_cutoff_date = saved);
    }
    // Sent with the save, so an office picked in another tab cannot redirect it.
    form.transform((d) => ({ ...d, office_id: props.office?.id })).put('/settings', { preserveScroll: true });
};
</script>

<template>
    <Head title="System Settings" />

    <PageHeader title="System Settings" description="The agency name, and the settings of each office." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Administration' }, { label: 'System Settings' }]" />

    <form class="mx-auto max-w-3xl" @submit.prevent="submit">
        <Card title="All Offices" icon="cog" class="mb-6">
            <TextInput id="agency_name" v-model="form.agency_name" label="Agency Name" maxlength="255" placeholder="Printed on all receipts" helper-text="Printed at the top of every official receipt." :error="form.errors.agency_name" />
        </Card>

        <Alert v-if="!office" tone="warning" class="mb-6">The other settings belong to an office. Choose one at the top of the page to see and change them.</Alert>
        <Card v-if="office" :title="`Settings of ${office.name}`" icon="building" class="mb-6">
            <div class="space-y-6">
                <TextInput id="low_or_number_alert" v-model="form.low_or_number_alert" type="number" label="Low OR Number Alert Threshold" required min="1" max="999" step="1" helper-text="When this many OR numbers or fewer remain (the active range plus any recycled numbers), a warning appears on Issue Official Receipt and on the dashboard. A whole number from 1 to 999." :error="form.errors.low_or_number_alert" />

                <div>
                    <TextInput id="low_or_alert_frequency" v-model="form.low_or_alert_frequency" type="number" label="Low OR Number Alert Frequency" required min="1" max="999" step="1" helper-text="How many more ORs must be issued before the low-number warning shows again while the numbers stay at or below the threshold. It shows at once when they first become low. 1 shows it after every receipt. 'Used up' and 'no active range' are never delayed." :error="form.errors.low_or_alert_frequency" />
                    <p class="mt-1 text-sm font-medium text-text-muted" aria-live="polite">
                        {{ Number(form.low_or_alert_frequency) === 1 ? 'Now: the warning appears after every issued receipt while numbers are low.' : `Now: the warning appears at once, then after every ${Number(form.low_or_alert_frequency).toLocaleString('en-US')} more issued receipts while numbers are low.` }}
                    </p>
                </div>

                <TextInput id="lx300_printer" v-model="form.lx300_printer" label="LX-300 Printer Name" maxlength="255" placeholder="e.g. \\localhost\LX300" helper-text="This office's own printer. Its shared path for direct ESC/P printing, e.g. \\localhost\LX300 when the printer is attached to the server. The URRS server must be able to reach it. Leave it empty if the office prints from the PDF only. Share the printer first (Printer properties → Sharing). A port such as LPT1 also works. A plain printer name such as EPSON LX-300+II does not print: it is refused instead of reporting a false success." :error="form.errors.lx300_printer" />

                <Switch id="or_print_confirm" v-model="form.or_print_confirm" label="OR Pre-Print Confirmation" description="Show the receipt details and the print history before every Print (PDF and LX-300). On unless changed. Off opens the receipt directly; the Printed Before warning and the print history still apply." />

                <div>
                    <label for="legacy_cutoff_date" class="block text-sm font-medium text-text">Legacy Cutoff Date</label>
                    <DatePicker id="legacy_cutoff_date" v-model="form.legacy_cutoff_date" type="date" clearable :max="today" class="mt-1 max-w-[14rem]" />
                    <p class="mt-1 text-xs text-text-muted">The last day this office's legacy OR system issued receipts of its own, before URRS took over. Check it against the newest ORDATE of the office's own receipts in the legacy orrec.dbf. The Legacy System Export only exports periods that start the day after it. Leave it empty if this office never used the legacy system; the export then stays off.</p>
                    <p class="mt-1 text-sm font-medium text-text-muted" aria-live="polite">{{ cutoffNote }}</p>
                    <p v-if="form.errors.legacy_cutoff_date" class="mt-1 text-sm text-danger-fg">{{ form.errors.legacy_cutoff_date }}</p>
                </div>
            </div>
        </Card>
        <div class="flex justify-end"><Button type="submit" icon="check" :disabled="form.processing">{{ office ? 'Save settings' : 'Save agency name' }}</Button></div>
    </form>
</template>
