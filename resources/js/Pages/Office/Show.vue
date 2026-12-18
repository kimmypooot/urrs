<script setup>
import { Head } from '@inertiajs/vue3';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import StatusBadge from '@cscro8/ui/Components/UI/StatusBadge.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** One office: its details, the funds it may use, and the people IMIS places in it. */
defineProps({
    office: { type: Object, required: true },
    config: { type: Object, required: true },
    fundNames: { type: Object, required: true },
    users: { type: Array, required: true },
});
</script>

<template>
    <Head :title="office.office_name" />

    <PageHeader :title="office.office_name" :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Office Management', href: '/office' }, { label: office.office_name }]">
        <template #actions>
            <Button variant="outline" href="/office">Back</Button>
            <Button icon="pencil" :href="`/office/${office.id}/edit`">Edit</Button>
        </template>
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-2">
        <Card title="Details">
            <dl class="grid grid-cols-3 gap-y-3 text-sm">
                <dt class="text-text-muted">Status</dt>
                <dd class="col-span-2"><StatusBadge :status="office.status === 'active' ? 'active' : 'inactive'" :label="office.status === 'active' ? 'Active' : 'Inactive'" /></dd>
                <dt class="text-text-muted">IMIS unit code</dt>
                <dd class="col-span-2">{{ office.imis_code ?? 'Not set' }}</dd>
                <dt class="text-text-muted">Address</dt>
                <dd class="col-span-2">{{ office.office_address }}</dd>
                <dt class="text-text-muted">Contact</dt>
                <dd class="col-span-2">{{ office.contact_details }}</dd>
            </dl>
        </Card>

        <Card title="Funds for new receipts">
            <p v-if="!config.configured" class="text-sm">Every fund may be used. No restriction has been set.</p>
            <template v-else>
                <Alert v-if="!config.funds.length" tone="danger">No funds are selected, so this office cannot issue new receipts.</Alert>
                <ul v-else class="space-y-1 text-sm">
                    <li v-for="f in config.funds" :key="f">
                        <strong>{{ f }}</strong> — {{ fundNames[f] }}
                        <Badge v-if="f === config.default" tone="success" class="ml-1">Default</Badge>
                    </li>
                </ul>
            </template>
        </Card>
    </div>

    <Card title="People" :description="`${users.length} signed-in user${users.length === 1 ? '' : 's'} placed here by IMIS.`" class="mt-6">
                <EmptyState v-if="!users.length" title="No one yet" description="Someone appears here after their first sign-in, or on Sync with IMIS, when their IMIS unit code matches this office's code." />
        <table v-else class="w-full text-sm">
            <thead>
                <tr class="border-b border-border text-left text-xs uppercase text-text-muted"><th class="py-2 pr-3">Name</th><th class="py-2 pr-3">Username</th><th class="py-2 pr-3">Position</th><th class="py-2">Role</th></tr>
            </thead>
            <tbody>
                <tr v-for="u in users" :key="u.username" class="border-b border-border last:border-0">
                    <td class="py-2 pr-3 font-medium">{{ u.name }}</td>
                    <td class="py-2 pr-3">{{ u.username }}</td>
                    <td class="py-2 pr-3">{{ u.position ?? '—' }}</td>
                    <td class="py-2">{{ u.role }}</td>
                </tr>
            </tbody>
        </table>
    </Card>
</template>
