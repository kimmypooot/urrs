<script setup>
import { computed, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useTextSearch } from '@/Composables/useTextSearch';

defineOptions({ layout: AppLayout });

/** A markdown document from /docs, already turned into safe HTML on the server. */
const props = defineProps({ title: String, html: String, toc: Array, updated: String, version: String });

const articleRef = ref(null);
const inputRef = ref(null);
const { term, searched, count, current, type, step, clear } = useTextSearch(articleRef);

const status = computed(() => {
    if (!searched.value) return '';

    return count.value ? `Match ${current.value + 1} of ${count.value}. Press Enter for next.` : 'No matches found.';
});

const buttonClass = 'rounded-md p-1.5 text-text-muted hover:bg-surface-muted hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring';

const clearAndStay = () => {
    clear();
    inputRef.value?.focus();
};

watch(() => props.html, clear);
</script>

<template>
    <Head :title="title" />

    <PageHeader :title="title" :description="`Version ${version}${updated ? ' · updated ' + updated : ''}`" :breadcrumbs="[{ label: 'Home', href: '/dashboard' }, { label: 'Documentation' }, { label: title }]" />

    <!-- Stays in reach under the top bar, so Next and Previous work from anywhere in the document. -->
    <div role="search" class="sticky top-16 z-10 -mx-1 mb-4 flex flex-wrap items-center gap-x-3 gap-y-1 bg-surface-muted px-1 py-3 print:hidden">
        <div class="relative w-full sm:w-96">
            <Icon name="search" size="sm" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-text-muted" />
            <input
                id="doc-search"
                ref="inputRef"
                type="text"
                role="searchbox"
                :value="term"
                data-portal-search
                autocomplete="off"
                placeholder="Search document…"
                :aria-label="`Search ${title}`"
                class="form-control block w-full py-2 pr-28 pl-9"
                @input="type($event.target.value)"
                @keydown.enter.prevent="step($event.shiftKey ? -1 : 1)"
                @keydown.esc="clear"
            />
            <div v-if="term" class="absolute inset-y-0 right-1 flex items-center">
                <template v-if="count">
                    <button type="button" :class="buttonClass" aria-label="Previous match" title="Previous match (Shift+Enter)" @click="step(-1)"><Icon name="chevronUp" size="sm" /></button>
                    <button type="button" :class="buttonClass" aria-label="Next match" title="Next match (Enter)" @click="step(1)"><Icon name="chevronDown" size="sm" /></button>
                </template>
                <button type="button" :class="buttonClass" aria-label="Clear search" title="Clear search (Esc)" @click="clearAndStay"><Icon name="close" size="sm" /></button>
            </div>
        </div>
        <p role="status" class="text-sm text-text-muted">{{ status }}</p>
    </div>

    <div class="grid gap-6 lg:grid-cols-[16rem_minmax(0,1fr)]">
        <nav v-if="toc.length > 1" aria-label="Contents" class="print:hidden lg:sticky lg:top-36 lg:max-h-[calc(100vh-10rem)] lg:self-start lg:overflow-y-auto">
            <Card title="Contents">
                <ul class="space-y-1 text-sm">
                    <li v-for="t in toc" :key="t.id"><a :href="`#${t.id}`" class="text-text-muted hover:text-text hover:underline">{{ t.text }}</a></li>
                </ul>
            </Card>
        </nav>
        <Card :class="toc.length > 1 ? '' : 'lg:col-span-2'">
            <article ref="articleRef" class="doc" v-html="html" />
        </Card>
    </div>
</template>

<style scoped>
.doc :deep(h1) { font-size: 1.5rem; font-weight: 700; margin: 0 0 .75rem; }
.doc :deep(h2) { font-size: 1.25rem; font-weight: 600; margin: 2rem 0 .5rem; padding-top: .5rem; border-top: 1px solid var(--color-border, #e5e7eb); scroll-margin-top: 9rem; }
.doc :deep(h3) { font-size: 1.05rem; font-weight: 600; margin: 1.25rem 0 .4rem; scroll-margin-top: 9rem; }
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
.doc :deep(mark) { background: #fff176; color: #222; border-radius: 2px; }
.doc :deep(mark.is-current) { background: #ff9800; color: #222; }
@media print { .doc :deep(mark) { background: none; color: inherit; } }
</style>
