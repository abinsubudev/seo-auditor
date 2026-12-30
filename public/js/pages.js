import { button, el, icon, mark, number, plural, safeLink, searchBox, segments, short, size, time } from './ui.js';

// Google cuts a title by its width, not by its letters
const ruler = document.createElement('canvas').getContext('2d');
function cut(text, font, most) {
    ruler.font = font;
    if (ruler.measureText(text).width <= most) return text;
    let end = text.length;
    while (end && ruler.measureText(text.slice(0, end) + ' …').width > most) end--;
    return text.slice(0, end).replace(/\s+\S*$/, '') + ' …';
}

const hidden = (page) => page.noindex || page.blocked || page.elsewhere;
const status = (page) => (page.blocked ? ['bad', 'Blocked'] : page.noindex ? ['bad', 'Noindex'] : page.elsewhere ? ['bad', 'Canonical elsewhere'] : ['good', 'Can appear']);

function drawer(page, report, close) {
    const problems = report.issues.filter((issue) => !issue.site && issue.places.some((place) => place.url === page.url));
    const [level, words] = status(page);
    const fact = (name, value, note) => el('div.fact', null, el('dt.fact-name', null, name), el('dd.fact-value', null, value, note && el('span.fact-note', null, note)));
    const letters = (text, from, to) => (!text ? 'Missing' : [...text].length > to ? 'Too long' : [...text].length < from ? 'Short' : 'Good length');
    return el('div.drawer-in', null,
        el('header.drawer-head', null,
            el('div.drawer-words', null, el('h2.drawer-title', { id: 'drawer-title' }, short(page.url, report.host)), el('a.drawer-link', { href: safeLink(page.url), target: '_blank', rel: 'noreferrer' }, 'Open the page', icon('out'))),
            button('icon-button', { 'aria-label': 'Close', onclick: close }, icon('close'))),
        el('h3.drawer-label', null, 'In the search results'),
        el('div.result', null,
            el('span.result-url', null, page.url),
            el('span.result-title', null, page.title ? cut(page.title, '20px Arial', 580) : 'Google makes up a title'),
            el('span.result-text', null, page.description ? cut(page.description, '14px Arial', 1040) : 'There is no description, so Google picks some text from the page.')),
        el(`p.result-status.is-${level}`, null, mark(level === 'good' ? 'passed' : 'error'), { Blocked: 'robots.txt keeps Google away from this page.', Noindex: 'This page says noindex, so it is not shown at all.', 'Canonical elsewhere': 'The canonical sends Google to another page, so this one is not shown.', 'Can appear': 'Google can show this page.' }[words]),
        el('dl.facts', null,
            fact('Title', plural([...page.title].length, 'letter'), letters(page.title, 15, 60)),
            fact('Description', plural([...page.description].length, 'letter'), letters(page.description, 50, 170)),
            fact('Canonical', page.canonical || 'None'),
            fact('Words', number(page.words)), fact('Links', number(page.links)), fact('Images', number(page.images)), fact('Answers in', time(page.wait)), fact('Size', size(page.size))),
        problems.length > 0 && el('h3.drawer-label', null, `${plural(problems.length, 'thing')} to fix`),
        problems.length > 0 && el('ul.drawer-issues', null, problems.map((issue) => el('li', null, el('a.drawer-issue', { href: `#issues/${issue.id}` }, mark(issue.level), el('span', null, issue.title), icon('chevron'))))),
        el('h3.drawer-label', null, 'Headings'),
        page.headings.length
            ? el('ul.outline', null, page.headings.map((one) => el('li.outline-row', { style: `padding-left:${(one.level - 1) * 18}px` }, el('span.outline-level', null, `h${one.level}`), one.text || el('i', null, 'empty'))))
            : el('p.empty', null, 'This page has no headings.'));
}

export function pages(report, route, go) {
    const state = { words: '', show: route.query.get('show') ?? 'all', by: 'problems', down: true };
    const sorts = {
        title: (page) => (page.title || page.url).toLowerCase(),
        problems: (page) => page.errors * 10000 + page.warnings * 100 + page.tips,
        status: (page) => (hidden(page) ? 1 : 0),
        words: (page) => page.words,
        wait: (page) => page.wait,
        size: (page) => page.size,
    };
    const body = el('tbody');
    const head = el('tr');
    const levels = el('div');
    const box = el('dialog.drawer', { 'aria-labelledby': 'drawer-title' });
    const close = () => box.close();
    box.addEventListener('click', (event) => { if (event.target === box) close(); });
    box.addEventListener('close', () => { if (location.hash.startsWith('#pages/')) history.replaceState(null, '', '#pages'); });

    const open = (page) => {
        box.replaceChildren(drawer(page, report, close));
        if (!box.open) box.showModal();
        box.scrollTop = 0;
        history.replaceState(null, '', `#pages/${encodeURIComponent(page.url)}`);
    };
    const draw = () => {
        const words = state.words.trim().toLowerCase();
        const kinds = { all: () => true, problems: (page) => page.errors || page.warnings, hidden };
        levels.replaceChildren(segments('Show', state.show, [['all', `All ${report.pages.length}`], ['problems', `With problems ${report.pages.filter(kinds.problems).length}`], ['hidden', `Not on Google ${report.pages.filter(hidden).length}`]], (show) => { state.show = show; draw(); }));
        const value = sorts[state.by];
        const rows = report.pages.filter(kinds[state.show] ?? kinds.all).filter((page) => !words || (page.url + ' ' + page.title).toLowerCase().includes(words))
            .sort((a, b) => (value(a) < value(b) ? -1 : value(a) > value(b) ? 1 : 0) * (state.down ? -1 : 1));
        head.replaceChildren(...[['title', 'Page'], ['problems', 'Problems'], ['status', 'On Google'], ['words', 'Words'], ['wait', 'Answers in'], ['size', 'Size']].map(([id, name]) =>
            el(`th${['words', 'wait', 'size'].includes(id) ? '.is-number' : ''}`, { scope: 'col', 'aria-sort': state.by === id ? (state.down ? 'descending' : 'ascending') : undefined },
                button('sort', { onclick: () => { state.down = state.by === id ? !state.down : id !== 'title'; state.by = id; draw(); } }, name, icon(state.by === id ? 'down' : 'sort')))));
        const count = (page, key, level) => page[key] > 0 && el(`span.count.is-${level}`, { title: plural(page[key], level) }, mark(level), String(page[key]));
        body.replaceChildren(...rows.map((page) => {
            const [level, text] = status(page);
            return el('tr.page-row', { onclick: (event) => { if (!event.target.closest('button')) open(page); } },
                el('td.page-cell', null, button('page-name', { onclick: () => open(page) }, page.title || 'No title'), el('span.page-path', null, short(page.url, report.host))),
                el('td', null, el('div.counts', null, page.errors || page.warnings || page.tips ? [count(page, 'errors', 'error'), count(page, 'warnings', 'warning'), count(page, 'tips', 'tip')] : el('span.count.is-passed', null, mark('passed'), 'None'))),
                el('td', null, el(`span.pill.is-${level}`, null, text)),
                el('td.is-number', null, number(page.words)), el(`td.is-number${page.wait > 800 ? '.is-slow' : ''}`, null, time(page.wait)), el('td.is-number', null, size(page.size)));
        }));
        if (!rows.length) body.append(el('tr', null, el('td.empty', { colSpan: 6 }, 'No page matches.')));
    };
    draw();
    const wanted = route.id && report.pages.find((page) => page.url === route.id);
    if (wanted) requestAnimationFrame(() => open(wanted));
    return el('div.view', null,
        el('section.panel.is-flush', { 'aria-label': 'Pages' },
            el('div.table-tools', null, levels, searchBox('Search pages…', '', (value) => { state.words = value; draw(); })),
            el('div.table-scroll', { tabindex: '0', role: 'region', 'aria-label': 'Table of pages' }, el('table.table', null, el('thead', null, head), body)),
            report.morePages > 0 && el('p.table-note', null, `${number(report.morePages)} more were found but not read, because an audit stops at ${report.pages.length} pages.`)),
        box);
}
