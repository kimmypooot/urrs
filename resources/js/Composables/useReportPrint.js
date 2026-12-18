import { onBeforeUnmount, onMounted } from 'vue';

/**
 * Lets a report page print itself from the browser. Marks <body> (the print
 * styles in app.css key off it) and sets the paper for the report only while
 * the page is open.
 *
 * @param {string} size  CSS page size and orientation, e.g. 'A4 portrait'
 * @param {string} margin  CSS page margin
 */
export function useReportPrint(size = 'A4 portrait', margin = '1in 10mm') {
    let style = null;

    onMounted(() => {
        document.body.classList.add('print-report');
        style = document.createElement('style');
        style.textContent = `@page { size: ${size}; margin: ${margin}; }`;
        document.head.appendChild(style);
    });

    onBeforeUnmount(() => {
        document.body.classList.remove('print-report');
        style?.remove();
    });

    return { print: () => window.print() };
}
