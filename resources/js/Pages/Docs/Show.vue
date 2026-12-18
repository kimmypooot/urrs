<script setup>
import { Head } from '@inertiajs/vue3';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

/** A markdown document from /docs, already turned into safe HTML on the server. */
defineProps({ title: String, html: String, toc: Array, updated: String, version: String });
</script>

<template>
    <Head :title="title" />

    <PageHeader :title="title" :description="`Version ${version}${updated ? ' · updated ' + updated : ''}`" :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Documentation' }, { label: title }]" />

    <div class="grid gap-6 lg:grid-cols-[16rem_1fr]">
        <nav v-if="toc.length > 1" aria-label="Contents" class="print:hidden lg:sticky lg:top-4 lg:max-h-[80vh] lg:self-start lg:overflow-y-auto">
            <Card title="Contents">
                <ul class="space-y-1 text-sm">
                    <li v-for="t in toc" :key="t.id"><a :href="`#${t.id}`" class="text-text-muted hover:text-text hover:underline">{{ t.text }}</a></li>
                </ul>
            </Card>
        </nav>
        <Card :class="toc.length > 1 ? '' : 'lg:col-span-2'">
            <article class="doc" v-html="html" />
        </Card>
    </div>
</template>

<style scoped>
.doc :deep(h1) { font-size: 1.5rem; font-weight: 700; margin: 0 0 .75rem; }
.doc :deep(h2) { font-size: 1.25rem; font-weight: 600; margin: 2rem 0 .5rem; padding-top: .5rem; border-top: 1px solid var(--color-border, #e5e7eb); scroll-margin-top: 1rem; }
.doc :deep(h3) { font-size: 1.05rem; font-weight: 600; margin: 1.25rem 0 .4rem; scroll-margin-top: 1rem; }
.doc :deep(p), .doc :deep(li) { line-height: 1.6; }
.doc :deep(p) { margin: .5rem 0; }
.doc :deep(ul) { list-style: disc; padding-left: 1.5rem; margin: .5rem 0; }
.doc :deep(ol) { list-style: decimal; padding-left: 1.5rem; margin: .5rem 0; }
.doc :deep(code) { font-family: ui-monospace, monospace; font-size: .85em; background: rgba(127, 127, 127, .15); padding: .1rem .3rem; border-radius: .25rem; }
.doc :deep(pre) { overflow-x: auto; background: rgba(127, 127, 127, .12); padding: .75rem; border-radius: .5rem; margin: .75rem 0; }
.doc :deep(pre code) { background: none; padding: 0; }
.doc :deep(table) { display: block; overflow-x: auto; border-collapse: collapse; margin: .75rem 0; font-size: .9rem; }
.doc :deep(th), .doc :deep(td) { border: 1px solid var(--color-border, #e5e7eb); padding: .35rem .6rem; text-align: left; }
.doc :deep(th) { font-weight: 600; background: rgba(127, 127, 127, .1); }
.doc :deep(blockquote) { border-left: 3px solid var(--color-border, #e5e7eb); padding-left: .75rem; margin: .75rem 0; color: var(--color-text-muted, #6b7280); }
.doc :deep(hr) { margin: 1.25rem 0; }
.doc :deep(a) { text-decoration: underline; }
</style>
