<script setup>
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import Combobox from '@cscro8/ui/Components/Forms/Combobox.vue';

/**
 * Who prepared and approved this report. Starts as the office's defaults (Maintenance, Signatories); a different
 * pick reloads the page with it, and the PDF and CSV links carry it, so what you see is what prints.
 */
const signers = computed(() => usePage().props.reportSigners);

const pick = (name) => {
    const query = Object.fromEntries(new URLSearchParams(window.location.search));
    router.get(window.location.pathname, { ...query, prepared_by: name }, { preserveState: true, preserveScroll: true, replace: true });
};
</script>

<template>
    <div v-if="signers && signers.options.length" class="mb-4 grid gap-3 rounded-md bg-surface-muted p-3 sm:grid-cols-2">
        <div>
            <label for="prepared_by" class="mb-1 block text-xs font-medium text-text-muted">Prepared by</label>
            <Combobox id="prepared_by" :model-value="signers.selected.prepared_by" :options="signers.options" placeholder="Choose who prepared it" @update:model-value="pick($event)" />
        </div>
        <div>
            <p class="mb-1 block text-xs font-medium text-text-muted">Approved by (head of office)</p>
            <p class="form-control px-3 py-2 text-sm" :class="signers.approved.name ? 'text-text' : 'text-text-muted'">
                {{ signers.approved.name ? `${signers.approved.name}${signers.approved.designation ? ' — ' + signers.approved.designation : ''}` : 'Not set: sync the signatories from IMIS' }}
            </p>
        </div>
    </div>
</template>
