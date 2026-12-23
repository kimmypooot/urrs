import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

/**
 * Which office a page's save is for. People who see every office save for the
 * one shown, and must pick one first; everyone else saves for their own and
 * needs nothing here. The server decides again (SaveToOneOffice).
 */
export function useSaveOffice() {
    const page = usePage();

    const view = computed(() => page.props.officeView);
    const mustChoose = computed(() => Boolean(view.value?.offices.length) && !view.value.current);
    const officeName = computed(() => view.value?.offices.find((o) => o.value === view.value.current)?.label ?? null);

    /** The form's data with the office this page shows, so a pick made in another tab cannot redirect the save. */
    const withOffice = (data) => (view.value ? { ...data, office_id: view.value.current } : data);

    return { mustChoose, officeName, withOffice };
}
