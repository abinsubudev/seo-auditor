// Small helpers shared by every view.

/**
 * el('a.link', { href }, 'text', child) makes an element.
 * Text always goes in as text, never as HTML, because most of it comes from other people's websites.
 */
export function el(name, attributes, ...children) {
    const [tag, ...classes] = name.split('.');
    const node = document.createElement(tag);
    if (classes.length) node.className = classes.join(' ');
    for (const [key, value] of Object.entries(attributes ?? {})) {
        if (value === undefined || value === null || value === false) continue;
        if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
        else if (key in node && typeof value !== 'string') node[key] = value;
        else node.setAttribute(key, value === true ? '' : value);
    }
    node.append(...children.flat().filter((child) => child !== null && child !== undefined && child !== false));
    return node;
}

const PATHS = {
    overview: 'M4 13h6V4H4zM14 20h6v-9h-6zM4 20h6v-3H4zM14 7h6V4h-6z',
    issues: 'M12 4l9 16H3zM12 10v4M12 17v.4',
    pages: 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6',
    checks: 'M4 6l1.5 1.5L8 5M4 13l1.5 1.5L8 12M4 20l1.5 1.5L8 19M12 6h8M12 13h8M12 20h8',
    speed: 'M4.5 18a9 9 0 1 1 15 0M12 13l4-4',
    search: 'M11 5a6 6 0 1 0 0 12 6 6 0 0 0 0-12zM15.5 15.5L20 20',
    chevron: 'M9 6l6 6-6 6',
    dots: 'M12 5v.1M12 12v.1M12 19v.1',
    down: 'M6 9l6 6 6-6',
    back: 'M10 6l-6 6 6 6M4 12h16',
    check: 'M5 12.5l4.5 4.5L19 7.5',
    close: 'M6 6l12 12M18 6L6 18',
    copy: 'M9 9h11v11H9zM15 9V4H4v11h5',
    download: 'M12 4v11M7 11l5 5 5-5M5 20h14',
    print: 'M7 9V4h10v5M7 17H4V9h16v8h-3M7 14h10v6H7z',
    again: 'M20 12a8 8 0 1 1-2.6-5.9M20 3v5h-5',
    out: 'M9 5H5v14h14v-4M13 5h6v6M19 5l-9 9',
    moon: 'M19.5 14.5A8 8 0 0 1 9.500 4.500a8 8 0 1 0 10 10z',
    sun: 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 2.500V5M12 19v2.500M2.500 12H5M19 12h2.500M5.300 5.300L7 7M17 17l1.700 1.700M5.300 18.700L7 17M17 7l1.700-1.700',
    phone: 'M7 3h10v18H7zM11 18h2',
    computer: 'M3 5h18v11H3zM9 20h6M12 16v4',
    plus: 'M12 5v14M5 12h14',
    trash: 'M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13',
    sort: 'M8 9l4-4 4 4M8 15l4 4 4-4',
    code: 'M8 7l-5 5 5 5M16 7l5 5-5 5',
    json: 'M8 4H6v6l-2 2 2 2v6h2M16 4h2v6l2 2-2 2v6h-2',
};

export function icon(name) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('class', 'icon');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    svg.innerHTML = `<path d="${PATHS[name]}"/>`;
    return svg;
}

/** A mark with its own shape for each level, so colour is never the only sign. */
export const LEVELS = { error: ['Error', 'Errors'], warning: ['Warning', 'Warnings'], tip: ['Tip', 'Tips'], passed: ['Passed', 'Passed'] };
export const mark = (level) => el(`span.mark.is-${level}`, { 'aria-hidden': 'true' });
export const badge = (level) => el(`span.badge.is-${level}`, null, mark(level), LEVELS[level][0]);

export const button = (name, attributes, ...children) => el(name.startsWith('button') ? name : `button.${name}`, { type: 'button', ...attributes }, ...children);

/** One choice out of a few. */
export function segments(label, value, choices, onPick) {
    return el('div.segments', { role: 'group', 'aria-label': label }, choices.map(([id, ...content]) => button('segment', { 'aria-pressed': String(id === value), onclick: () => onPick(id) }, ...content)));
}

export function searchBox(placeholder, value, onInput) {
    const input = el('input.search-input', { type: 'search', placeholder, 'aria-label': placeholder.replace('…', ''), value });
    input.addEventListener('input', () => onInput(input.value));
    return el('label.search', null, icon('search'), input);
}

export const number = (value) => value.toLocaleString('en-IN');
export const plural = (count, word) => `${number(count)} ${word}${count === 1 ? '' : /(?:s|x|ch|sh)$/.test(word) ? 'es' : 's'}`;
export const size = (bytes) => (bytes >= 1e6 ? `${(bytes / 1e6).toFixed(1)} MB` : bytes >= 1000 ? `${Math.round(bytes / 1000)} KB` : bytes ? `${bytes} bytes` : 'Unknown');
export const time = (ms) => (ms >= 1000 ? `${(ms / 1000).toFixed(1)} s` : `${ms} ms`);
export const day = (iso) => new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
export const dayAndTime = (iso) => `${day(iso)}, ${new Date(iso).toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' })}`;

/** /pepper for a page on the site, shop.com/pepper for one that isn't. */
export function short(url, host) {
    try {
        const parts = new URL(url);
        const path = decodeURI(parts.pathname + parts.search);
        return parts.host === host ? path : parts.host + path;
    } catch {
        return url;
    }
}

export const safeLink = (url) => (/^https?:/i.test(url) ? url : undefined);
export const scoreLevel = (score) => (score >= 90 ? 'good' : score >= 70 ? 'fair' : score >= 40 ? 'weak' : 'bad');

let hideToast;
export function toast(text) {
    const box = document.getElementById('toast');
    box.textContent = text;
    box.classList.add('is-shown');
    clearTimeout(hideToast);
    hideToast = setTimeout(() => box.classList.remove('is-shown'), 2600);
}

export async function copy(text, said = 'Copied') {
    try {
        await navigator.clipboard.writeText(text);
        toast(said);
    } catch {
        toast('Your browser blocked copying');
    }
}

export function save(content, name, type) {
    const link = el('a', { href: URL.createObjectURL(new Blob([content], { type })), download: name });
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 5000);
}
