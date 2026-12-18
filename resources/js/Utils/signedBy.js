import { usePage } from '@inertiajs/vue3';

/** "&prepared_by=…&approved_by=…" for a report's PDF or CSV link, from the names chosen on the page. */
export const signedBy = () => {
    const chosen = usePage().props.reportSigners?.selected;

    return chosen ? '&' + new URLSearchParams({ prepared_by: chosen.prepared_by }) : '';
};
