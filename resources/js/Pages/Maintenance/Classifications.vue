<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import ActionButton from '@cscro8/ui/Components/UI/ActionButton.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import FormModal from '@/Components/Admin/FormModal.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/**
 * Collection classifications: the categories and subcategories account codes are
 * filed under. They set the sections, order and subtotals of the Fund Remittance
 * report. Each window sends back what it was opened on (seen_*) so the server can
 * refuse a save made on stale data instead of overwriting someone else's change.
 */
const props = defineProps({ categories: { type: Array, required: true } });

const count = (n, one, many) => `${n.toLocaleString()} ${n === 1 ? one : many}`;
const alpha = (i) => {
    let label = '';
    for (let n = i + 1; n > 0; n = Math.floor((n - 1) / 26)) label = String.fromCharCode(65 + ((n - 1) % 26)) + label;
    return label;
};
// Letters count only the active sections, as on the report.
const letters = computed(() => {
    let i = 0;
    return Object.fromEntries(props.categories.map((c) => [c.id, c.active ? alpha(i++) : null]));
});

const window_ = ref(null); // 'category' | 'subcategory' | 'subtotal' | null
const cat = ref(null); // the category the window is about
const entry = ref(null); // the entry being edited, or null when adding
const form = useForm({ id: '', category_id: '', name: '', seen_name: '', seen_subtotal: '', seen_after: '', after: '0', subtotal: 'own', subtotal_new: '' });

/** "First", then "After …" for every sibling; returns the entry's present position. */
const positionsOf = (siblings, id) => {
    const out = [{ value: '0', label: 'First' }];
    let here = '0';
    let prev = '0';
    for (const x of siblings) {
        if (x.id === id) {
            here = prev;
            continue;
        }
        out.push({ value: String(x.id), label: `After ${x.name}${x.active ? '' : ' (inactive)'}` });
        prev = String(x.id);
    }

    return { options: out, here: id ? here : prev }; // a new entry goes last
};

const siblings = computed(() => (window_.value === 'category' ? props.categories : cat.value?.subs ?? []));
const positions = computed(() => positionsOf(siblings.value, entry.value?.id));
const subtotalOptions = computed(() => {
    const seen = new Set();
    const groups = (cat.value?.subs ?? []).filter((s) => s.subtotal !== null && !seen.has(s.subtotal) && seen.add(s.subtotal));

    return [{ value: 'own', label: 'Its own subtotal' }, ...groups.map((s) => ({ value: `group:${s.subtotal}`, label: `Shared: ${s.subtotal}` })), { value: 'new', label: 'A new shared subtotal…' }];
});
const sharedMembers = computed(() => (cat.value?.subs ?? []).filter((s) => s.subtotal === entry.value?.subtotal).map((s) => s.name));

const openWindow = (kind, category = null, row = null) => {
    form.reset();
    form.clearErrors();
    window_.value = kind;
    cat.value = category;
    entry.value = row;
    const base = kind === 'category' ? props.categories : category?.subs ?? [];
    const here = positionsOf(base, row?.id).here;
    Object.assign(form, { id: row?.id ?? '', category_id: category?.id ?? '', name: row?.name ?? '', seen_name: row?.name ?? '', seen_after: row ? here : '', after: here });
    if (kind === 'subcategory') Object.assign(form, { seen_subtotal: row?.subtotal ?? '', subtotal: row?.subtotal != null ? `group:${row.subtotal}` : 'own' });
    if (kind === 'subtotal') Object.assign(form, { seen_subtotal: row.subtotal, name: row.subtotal });
};
const close = () => (window_.value = null);

const save = () => {
    const url = { category: '/maintenance/classifications/category', subcategory: '/maintenance/classifications/subcategory', subtotal: '/maintenance/classifications/subtotal' }[window_.value];
    const method = entry.value && window_.value !== 'subtotal' ? 'put' : 'post';
    form[method](url, { preserveScroll: true, onSuccess: close });
};

const toggle = async (kind, x) => {
    const off = x.active;
    const ok = await confirm({
        title: `${off ? 'Deactivate' : 'Reactivate'} ${kind}`,
        text: `${x.name}: ${count(x.codes, 'account code', 'account codes')}. ${off ? 'It will no longer be offered for account codes. Nothing is deleted, and you can reactivate it at any time.' : 'It will be offered for account codes again.'}`,
        confirmText: off ? 'Deactivate' : 'Reactivate',
        tone: off ? 'danger' : 'primary',
    });
    if (ok) router.post(`/maintenance/classifications/${kind}/status`, { id: x.id, active: off ? '0' : '1' }, { preserveScroll: true });
};

const title = computed(() => ({ category: entry.value ? 'Edit category' : 'Add category', subcategory: entry.value ? 'Edit subcategory' : 'Add subcategory', subtotal: 'Rename shared subtotal' })[window_.value] ?? '');
const used = computed(() => (entry.value?.codes ? `${count(entry.value.codes, 'account code uses', 'account codes use')} this entry. A new name, position or subtotal also shows on past periods when their report is generated again. Amounts do not change.` : ''));
const sharedOf = (c) => {
    const groups = {};
    for (const s of c.subs) if (s.subtotal !== null) (groups[s.subtotal] ??= []).push(s);

    return Object.entries(groups);
};
</script>

<template>
    <Head title="Collection Classifications" />

    <PageHeader title="Collection Classifications" description="The categories and subcategories that account codes are filed under. They set the sections, order and subtotals of the Fund Remittance report." :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Maintenance' }, { label: 'Collection Classifications' }]">
        <template #actions>
            <Button icon="plus" @click="openWindow('category')">Add category</Button>
        </template>
    </PageHeader>

    <Alert tone="info" class="mb-4">
        The report reads this list each time it is generated, so a new name, order or subtotal also shows when you generate a past period again. Receipts and amounts never change. Keep the PDF of every report you have submitted.
    </Alert>

    <Card v-if="!categories.length">
        <EmptyState title="No categories yet" description="Add the first category, then its subcategories. Until account codes have a category, the report uses its built-in grouping." />
    </Card>

    <Card v-for="c in categories" :key="c.id" class="mb-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="break-words text-base font-semibold">{{ letters[c.id] ? `${letters[c.id]}. ` : '' }}{{ c.name }}</h2>
                <p class="mt-1 text-sm text-text-muted">
                    {{ count(c.subs.length, 'subcategory', 'subcategories') }}, {{ count(c.codes, 'account code', 'account codes') }}
                    <Badge v-if="!c.active" tone="neutral" class="ml-1">Inactive</Badge>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button v-if="c.active" variant="outline" size="sm" icon="plus" @click="openWindow('subcategory', c)">Add subcategory</Button>
                <ActionButton icon="pencil" tone="primary" :label="`Edit ${c.name}`" @click="openWindow('category', null, c)" />
                <Button v-if="!c.active || c.codes === 0" :variant="c.active ? 'outline' : 'success'" size="sm" @click="toggle('category', c)">{{ c.active ? 'Deactivate' : 'Reactivate' }}</Button>
            </div>
        </div>

        <p v-if="!c.subs.length" class="mt-3 text-sm text-text-muted">No subcategories. Account codes are filed directly under this category.</p>
        <div v-else class="mt-3 overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-border text-left text-xs uppercase text-text-muted">
                        <th class="py-2 pr-3">Subcategory</th>
                        <th class="py-2 pr-3 text-right">Account codes</th>
                        <th class="py-2 pr-3">Subtotal on report</th>
                        <th class="py-2" />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in c.subs" :key="s.id" class="border-b border-border last:border-0">
                        <td class="py-2 pr-3">{{ s.name }}<Badge v-if="!s.active" tone="neutral" class="ml-2">Inactive</Badge></td>
                        <td class="py-2 pr-3 text-right">{{ s.codes.toLocaleString() }}</td>
                        <td class="py-2 pr-3">
                            <template v-if="s.subtotal === null">Its own</template>
                            <template v-else><Badge tone="info" class="mr-1">Shared</Badge>{{ s.subtotal }}</template>
                        </td>
                        <td class="whitespace-nowrap py-2 text-right">
                            <ActionButton icon="pencil" tone="primary" :label="`Edit ${s.name}`" @click="openWindow('subcategory', c, s)" />
                            <Button v-if="c.active && (!s.active || s.codes === 0)" :variant="s.active ? 'outline' : 'success'" size="sm" class="ml-1" @click="toggle('subcategory', s)">{{ s.active ? 'Deactivate' : 'Reactivate' }}</Button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="sharedOf(c).length || (c.subs.length && c.direct > 0)" class="mt-3 space-y-1 border-t border-border pt-3 text-sm">
            <div v-for="[name, members] in sharedOf(c)" :key="name" class="flex flex-wrap items-center gap-2">
                <span><strong>{{ name }}</strong> is one subtotal for {{ members.map((m) => m.name).join(', ') }}.</span>
                <Button variant="outline" size="sm" @click="openWindow('subtotal', c, { subtotal: name, id: null })">Rename</Button>
            </div>
            <p v-if="c.subs.length && c.direct > 0" class="text-text-muted">{{ count(c.direct, 'account code is', 'account codes are') }} filed directly under this category, without a subcategory. Set one in Account Codes.</p>
        </div>
    </Card>

    <p v-if="categories.length" class="text-sm text-text-muted">An entry that account codes use cannot be deactivated. On the report, a section without collections in the period is left out and the letters close up.</p>

    <FormModal :open="window_ !== null" :title="title" id="classification" :processing="form.processing" :submit-label="entry || window_ === 'subtotal' ? 'Save changes' : 'Add'" @close="close" @submit="save">
        <Alert v-if="form.errors.name" tone="danger">{{ form.errors.name }}</Alert>

        <template v-if="window_ === 'subtotal'">
            <p class="text-sm">Used by {{ sharedMembers.join(', ') }}. The new name applies to all of them.</p>
            <TextInput id="cls-subtotal" v-model="form.name" label="Shared subtotal name" required maxlength="80" helper-text="Saved in capitals. Printed on the subtotal line of the report, also for past periods generated again." class="uppercase" />
        </template>

        <template v-else>
            <div v-if="window_ === 'subcategory'">
                <label for="cls-parent" class="block text-sm font-medium text-text">Category</label>
                <input id="cls-parent" :value="cat?.name" readonly class="mt-1 w-full rounded-md border border-border bg-surface-muted px-3 py-2 text-sm" />
            </div>
            <TextInput id="cls-name" v-model="form.name" :label="window_ === 'category' ? 'Category name' : 'Subcategory name'" required maxlength="80" :helper-text="window_ === 'category' ? 'Saved in capitals. This is the section heading on the report.' : 'Saved in capitals. This is the heading printed on the report.'" class="uppercase" />
            <div>
                <label for="cls-after" class="block text-sm font-medium text-text">{{ window_ === 'category' ? 'Position on the report' : 'Position in the category' }}</label>
                <Select id="cls-after" v-model="form.after" class="mt-1" :options="positions.options" />
            </div>
            <template v-if="window_ === 'subcategory'">
                <div>
                    <label for="cls-subtotal-choice" class="block text-sm font-medium text-text">Subtotal on report</label>
                    <Select id="cls-subtotal-choice" v-model="form.subtotal" class="mt-1" :options="subtotalOptions" />
                    <p class="mt-1 text-xs text-text-muted">Subcategories that share a subtotal are printed together, above one subtotal line.</p>
                </div>
                <TextInput v-if="form.subtotal === 'new'" id="cls-subtotal-new" v-model="form.subtotal_new" label="New shared subtotal name" required maxlength="80" helper-text="Then choose it for the other subcategories that share it." class="uppercase" />
            </template>
            <Alert v-if="used" tone="warning">{{ used }}</Alert>
        </template>
    </FormModal>
</template>
