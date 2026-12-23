<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import Combobox from '@cscro8/ui/Components/Forms/Combobox.vue';
import KitAppShell from '@cscro8/ui/Layouts/AppShell.vue';
import { focusFirstErrorAfterInvalidSubmits } from '@cscro8/ui/Utils/focusFirstError.js';
import UserMenu from '../Components/Navigation/UserMenu.vue';
import AppFooter from '../Components/Navigation/AppFooter.vue';
import AboutDialog from '../Components/Navigation/AboutDialog.vue';
import SessionTimeoutDialog from '../Components/Feedback/SessionTimeoutDialog.vue';
import { useBranding } from '../Composables/useBranding';

/**
 * URRS's authenticated shell: the shared AppShell (@cscro8/ui) filled with
 * URRS's own parts (brand, user menu, footer, dialogs). The sidebar the server
 * built for the person's role arrives as the `navigation` shared prop; the
 * admin variant docks open like the other IMIS systems, closes to a strip of
 * icons, and keeps one menu group open at a time, as the previous system did.
 */
const page = usePage();
const brand = useBranding();
const aboutOpen = ref(false);
const navItems = computed(() => page.props.navigation);
const nav = { roots: ['/dashboard'], storageKey: 'urrs.nav-open', accordion: true, local: Boolean(page.props.app?.local) };

// Regional Viewers and Administrators choose which office the pages show; blank is every office.
const officeView = computed(() => page.props.officeView);
const officeOptions = computed(() => [{ value: '', label: 'All offices' }, ...(officeView.value?.offices ?? [])]);
// The page starts afresh: what was typed for one office must not be saved for the next.
const pickOffice = (id) => router.post('/office-view', { office_id: id || null }, { preserveScroll: true, preserveState: false });

let removeErrorFocus;

onMounted(() => (removeErrorFocus = focusFirstErrorAfterInvalidSubmits()));
onBeforeUnmount(() => removeErrorFocus?.());
</script>

<template>
    <KitAppShell :nav-items="navItems" variant="admin" storage-key="urrs.sidebar-open" :default-open="true" rail lock-scroll :nav="nav">
        <template #brand>
            <img :src="brand.logo" alt="CSC" class="h-9 w-auto" />
            <span class="hidden flex-col sm:flex">
                <span class="text-lg leading-tight font-semibold text-link">URRS</span>
                <span class="text-2xs leading-tight text-text-muted">Unified Receipts and Reporting System</span>
            </span>
        </template>

        <template #actions>
            <div v-if="officeView" class="mr-2 w-36 min-w-0 sm:w-52 md:mr-3 md:w-64 xl:w-80">
                <Combobox id="office-view" :model-value="officeView.current ?? ''" :options="officeOptions" aria-label="Office shown" @update:model-value="pickOffice" />
            </div>
            <UserMenu v-if="page.props.auth.user" :user="page.props.auth.user" @about="aboutOpen = true" />
        </template>

        <template #overlays>
            <AboutDialog :open="aboutOpen" @close="aboutOpen = false" />
            <SessionTimeoutDialog v-if="page.props.auth.user" />
        </template>

        <template #footer>
            <AppFooter class="print:hidden" @about="aboutOpen = true" />
        </template>

        <slot />
    </KitAppShell>
</template>
