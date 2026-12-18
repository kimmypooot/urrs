<script setup>
import { Head, Link } from '@inertiajs/vue3';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** The report menu: one card per report the person may open. */
defineProps({ reports: { type: Array, required: true } });
</script>

<template>
    <Head title="Reports" />

    <PageHeader title="Reports" :description="`${reports.length} report${reports.length === 1 ? '' : 's'} available to you. Each opens with its own period and filters.`" :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Reports' }]" />

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <Link v-for="r in reports" :key="r.href" :href="r.href" class="group block rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-primary">
            <Card class="h-full transition group-hover:border-primary group-hover:shadow-md">
                <div class="flex items-start gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"><Icon :name="r.icon" class="h-5 w-5" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-text">{{ r.label }}</span>
                        <span class="mt-1 block text-sm text-text-muted">{{ r.description }}</span>
                    </span>
                    <Icon name="arrowRight" class="h-4 w-4 shrink-0 text-text-muted transition group-hover:translate-x-0.5 group-hover:text-primary" />
                </div>
            </Card>
        </Link>
    </div>
</template>
