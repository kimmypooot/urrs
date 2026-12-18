<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import { alert, toast } from '@cscro8/ui/Composables/useDialog';

/**
 * Print, through the verified flow. Every print goes through the same steps:
 *   1. GET print-check    the saved record and its history, fresh from the server.
 *                         The reply must be for the id AND OR number on screen.
 *   2. A preview of that record, or "Printed Before" when a print is recorded.
 *      (The OR Pre-Print Confirmation setting can skip the preview for a receipt with none recorded.)
 *   3. POST print-request with the OR number the person saw and a new request id.
 *                         The server re-reads the record, refuses a mismatch, records the request.
 *   4. The PDF opens in a NEW tab; the LX-300 job is sent by the server, which reports back on this page.
 * One print at a time: a second click is ignored until the first has finished. Wording never says
 * "printed": the system cannot see the paper.
 */
const props = defineProps({ or: { type: Object, required: true } });

const busy = ref(false);
const dialog = ref(null); // { kind: 'preview' | 'again', chk, history, output, uid, resolve }

const orId = () => props.or.id;
const orNo = () => props.or.or_no;
const sameReceipt = (d) => d && String(d.id) === String(orId()) && String(d.or_no) === String(orNo());

const newRequestId = () => [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('');
const xsrf = () => decodeURIComponent((document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/) ?? [])[1] ?? '');

/** The reply as data; a JSON refusal (409, 422 …) resolves with ok:false so the server's own sentence can be shown. */
async function call(method, path, body) {
    const response = await fetch(`/or/${orId()}/${path}`, {
        method,
        credentials: 'same-origin',
        cache: 'no-store',
        signal: AbortSignal.timeout(20000),
        headers: { Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf() } : {}) },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = await response.json().catch(() => null);
    if (!data || typeof data !== 'object') throw new Error('reply');
    return data;
}

const failed = (message) => alert({ title: 'Print request failed', text: message, icon: 'error', tone: 'danger' });
const mismatch = (d) => failed(`The server returned OR No. ${d?.or_no ?? '?'}, but this page shows OR No. ${orNo()}. Nothing was printed. Reload the page and check the receipt.`);

/** Shows the preview or the warning and waits for the answer. */
const ask = (kind, chk, history, output) => new Promise((resolve) => { dialog.value = { kind, chk, history, output, resolve }; });
const answer = (ok) => { const d = dialog.value; dialog.value = null; d.resolve(ok); };

const details = (chk) => [['OR No.', chk.or_no], ['OR Date', chk.or_date], ['Payor', chk.payor], ['Amount', chk.total], ['Fund', chk.fund], ...(chk.cancelled ? [['Status', 'CANCELLED (prints with a CANCELLED mark)']] : [])];

const lastAttempt = (h) => {
    if (!h?.last) return 'not available';
    return `${h.last.at} (${h.last.label}, ${h.last.output}, by ${h.last.by})${h.last.other_receipt ? ', for an earlier receipt with this number that was later deleted' : ''}`;
};

const historyNote = (h) => {
    if (h?.state === 'unknown') return `Print history before ${h.tracking_started ?? 'print tracking began'} was not recorded, so this receipt may already have been printed.`;
    return 'No print request has been recorded for this receipt.';
};

async function send(chk, output, uid, confirmed, direct) {
    const res = await call('POST', 'print-request', { expected_or_no: orNo(), request_uid: uid, output, confirm_reprint: confirmed });

    if (res.reason === 'needs_confirmation') {
        if (!sameReceipt(res)) return mismatch(res);
        if (!(await ask('again', chk, res.history, output))) return cancelled(true);

        return send(chk, output, uid, true, false);
    }
    if (!res.ok) return failed(res.message || 'The print request was refused. Nothing was printed.');
    if (!sameReceipt(res)) return mismatch(res);

    if (output === 'escp') {
        window.location.href = res.url; // the server sends the job and reports the outcome on the receipt page
        return 'navigating';
    }

    // A tab opened without a click can be blocked: then this page goes to the PDF itself.
    const tab = direct && !navigator.userActivation?.isActive ? null : window.open(res.url, '_blank', 'noopener');
    if (tab !== null) {
        toast.success(`${res.action === 'reprint' ? 'Reprint requested' : 'Print request initiated'} for OR No. **${res.or_no}**. Its PDF opened in a new tab: print from there.`);
    } else {
        await alert({ title: `Open the PDF for OR No. ${res.or_no}`, text: 'The browser may have blocked the new tab. The print request is recorded.', icon: 'warning', confirmText: 'Open PDF' });
        window.open(res.url, '_blank') || (window.location.href = res.url);
    }
    router.reload({ only: ['print'] }); // the new request appears in the history
}

const cancelled = (again) => toast.info(`${again ? 'Reprint' : 'Print'} of OR No. **${orNo()}** cancelled. Nothing was sent to the printer.`);

async function start(output) {
    if (busy.value) return;
    busy.value = true;
    let navigating = false;
    try {
        const chk = await call('GET', 'print-check');
        if (!chk.ok) return await failed(chk.message || 'This receipt could not be checked. Nothing was printed.');
        if (!sameReceipt(chk)) return await mismatch(chk);

        const recorded = Boolean(chk.history?.recorded);
        if (chk.confirm_before_print === false && !recorded) {
            navigating = (await send(chk, output, newRequestId(), false, true)) === 'navigating';
        } else if (await ask(recorded ? 'again' : 'preview', chk, chk.history, output)) {
            navigating = (await send(chk, output, newRequestId(), recorded, false)) === 'navigating';
        } else {
            cancelled(recorded);
        }
    } catch {
        await failed('The receipt to print could not be reached. Check your connection. Nothing was printed.');
    } finally {
        if (!navigating) busy.value = false;
    }
}
</script>

<template>
    <Button icon="printer" :disabled="busy" title="Print this receipt (PDF)" @click="start('pdf')">Print</Button>
    <Button variant="outline" icon="printer" :disabled="busy" title="Send this receipt to the LX-300 dot-matrix printer" @click="start('escp')">LX-300</Button>

    <Modal v-if="dialog" :open="true" size="md" :tone="dialog.kind === 'again' ? 'danger' : 'primary'" icon="printer"
        :title="dialog.kind === 'again' ? 'This Official Receipt Has Been Printed Before' : `Print OR No. ${dialog.chk.or_no}`" @close="answer(false)">
        <p v-if="dialog.kind === 'again'" class="mb-3 text-sm text-text">
            OR No. <strong>{{ dialog.chk.or_no }}</strong> has a previously recorded print attempt. Last recorded attempt: {{ lastAttempt(dialog.history) }}.
        </p>
        <p v-else class="mb-3 text-sm text-text">
            Check that this is the receipt you mean to print, and that the paper form in the printer is OR No. <strong>{{ dialog.chk.or_no }}</strong>.
        </p>
        <dl class="grid grid-cols-[7rem_1fr] gap-x-3 gap-y-1 rounded-md bg-surface-muted p-3 text-sm">
            <template v-for="[label, value] in details(dialog.chk)" :key="label">
                <dt class="text-text-muted">{{ label }}</dt>
                <dd class="font-medium text-text">{{ value }}</dd>
            </template>
        </dl>
        <p class="mt-3 text-sm text-text-muted">{{ dialog.kind === 'again' ? 'Do you want to print this Official Receipt again?' : historyNote(dialog.history) }}</p>
        <template #footer>
            <Button variant="outline" @click="answer(false)">Cancel</Button>
            <Button :variant="dialog.kind === 'again' ? 'danger' : 'primary'" icon="printer" @click="answer(true)">
                {{ dialog.kind === 'again' ? 'Print Again' : dialog.output === 'escp' ? 'Send to LX-300' : 'Open PDF to Print' }}
            </Button>
        </template>
    </Modal>
</template>
