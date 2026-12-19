import { onBeforeUnmount, ref } from 'vue';

const MIN_LENGTH = 2;
const PAUSE_MS = 200;
const BLOCKS = 'p, li, td, th, h1, h2, h3, h4, h5, h6, pre, blockquote';

/** The term as typed, matched literally; any run of spaces, and either style of quote, will do. */
const patternFor = (term) =>
    new RegExp(
        term
            .replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
            .replace(/\s+/g, '\\s+')
            .replace(/['‘’]/g, "['‘’]")
            .replace(/["“”]/g, '["“”]'),
        'gi',
    );

/** The text nodes under `root`, in runs that read as one piece of text (a paragraph, a cell). */
function textRuns(root) {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    const runs = [];
    let block;

    while (walker.nextNode()) {
        const node = walker.currentNode;
        const own = node.parentElement.closest(BLOCKS);
        if (!runs.length || own !== block) runs.push([]);
        block = own;
        runs.at(-1).push(node);
    }

    return runs;
}

/**
 * Find-as-you-type inside an element already on the page. It matches the words
 * people read, never the markup, so a phrase that is partly bold is found and
 * tags, ids and links stay as they were. `root` is a template ref.
 */
export function useTextSearch(root) {
    const term = ref('');
    const searched = ref(false);
    const count = ref(0);
    const current = ref(-1);
    let matches = []; // each match is the <mark>s it spans
    let timer = null;

    const unmark = () => {
        const parents = new Set();
        matches.flat().forEach((mark) => {
            if (mark.parentNode) parents.add(mark.parentNode);
            mark.replaceWith(...mark.childNodes);
        });
        parents.forEach((parent) => parent.normalize());
        matches = [];
        count.value = 0;
        current.value = -1;
        searched.value = false;
    };

    const go = (index) => {
        matches[current.value]?.forEach((mark) => mark.classList.remove('is-current'));
        current.value = (index + matches.length) % matches.length;
        const marks = matches[current.value];
        marks.forEach((mark) => mark.classList.add('is-current'));
        // At once, not gliding: in a document this long a glide lags behind quick presses of Enter.
        marks[0].scrollIntoView({ block: 'center' });
    };

    const markRun = (nodes, pattern) => {
        const found = [...nodes.map((node) => node.data).join('').matchAll(pattern)].map((m) => ({ start: m.index, end: m.index + m[0].length, marks: [] }));
        if (!found.length) return;

        let offset = 0;
        nodes.forEach((node) => {
            const text = node.data;
            const from = offset;
            offset += text.length;
            const inside = found.filter((m) => m.start < offset && m.end > from);
            if (!inside.length) return;

            const pieces = document.createDocumentFragment();
            let at = 0;
            inside.forEach((m) => {
                const start = Math.max(m.start - from, 0);
                const end = Math.min(m.end - from, text.length);
                const mark = document.createElement('mark');
                mark.textContent = text.slice(start, end);
                m.marks.push(mark);
                pieces.append(text.slice(at, start), mark);
                at = end;
            });
            pieces.append(text.slice(at));
            node.replaceWith(pieces);
        });
        matches.push(...found.map((m) => m.marks));
    };

    const run = () => {
        clearTimeout(timer);
        timer = null;
        unmark();
        const wanted = term.value.trim();
        if (wanted.length < MIN_LENGTH || !root.value) return;

        const pattern = patternFor(wanted);
        textRuns(root.value).forEach((nodes) => markRun(nodes, pattern));
        searched.value = true;
        count.value = matches.length;
        if (matches.length) go(0);
    };

    /** Type into the box: the search runs once the person pauses. */
    const type = (value) => {
        term.value = value;
        clearTimeout(timer);
        timer = setTimeout(run, PAUSE_MS);
    };

    /** Next (1) or previous (-1) match, round and round; a search still waiting runs first. */
    const step = (by) => {
        if (timer) run();
        else if (matches.length) go(current.value + by);
    };

    const clear = () => {
        clearTimeout(timer);
        timer = null;
        term.value = '';
        unmark();
    };

    onBeforeUnmount(() => clearTimeout(timer));

    return { term, searched, count, current, type, step, clear };
}
