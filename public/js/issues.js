import { badge, button, copy, el, icon, LEVELS, mark, number, plural, safeLink, searchBox, segments, short } from './ui.js';
import { placeOf } from './overview.js';
import { store } from './store.js';

const SHOWN = 20;

/** One problem in full: why, how, the code to paste and every place it was found. */
function detail(issue, report, { back, refresh }) {
    const done = store.isDone(report.host, issue.id);
    const groupName = report.groups.find((group) => group.id === issue.group).name;

    // one address with everything found on it
    const places = new Map();
    for (const place of issue.places) places.set(place.url, [...(places.get(place.url) ?? []), ...(place.found ? [place.found] : [])]);
    // the same thing on nearly every page sits in the header, the footer or the theme
    const seen = new Map();
    for (const found of places.values()) for (const one of new Set(found)) seen.set(one, (seen.get(one) ?? 0) + 1);
    const shared = places.size > 2 && !issue.site ? [...seen].filter(([, count]) => count >= Math.max(3, places.size * 0.8)).map(([one]) => one) : [];
    const total = places.size;
    if (shared.length) {
        for (const [url, found] of places) {
            const own = found.filter((one) => !shared.includes(one));
            if (own.length) places.set(url, own);
            else places.delete(url);
        }
    }
    const list = el('ul.places');
    let words = '';
    let all = false;
    const draw = () => {
        const wanted = words.trim().toLowerCase();
        const entries = [...places].filter(([url, found]) => !wanted || (url + ' ' + found.join(' ')).toLowerCase().includes(wanted));
        const shown = all ? entries : entries.slice(0, SHOWN);
        list.replaceChildren(...shown.map(([url, found]) => el('li.place', null,
            el('div.place-head', null,
                el('a.place-url', { href: safeLink(url), target: '_blank', rel: 'noreferrer' }, short(url, report.host), icon('out')),
                found.length > 1 && el('span.place-count', null, `${found.length} here`)),
            found.length > 0 && el('ul.found', null, found.slice(0, 5).map((one) => el('li.found-one', null, one)), found.length > 5 && el('li.found-more', null, `and ${found.length - 5} more`)))));
        if (!entries.length) list.append(el('li.empty', null, 'No address matches.'));
        if (entries.length > shown.length) list.append(el('li', null, button('btn-line', { onclick: () => { all = true; draw(); } }, `Show all ${entries.length}`)));
        if (issue.more && (all || entries.length <= SHOWN)) list.append(el('li.empty', null, `${number(issue.more)} more like these were left out of the report.`));
    };
    draw();

    return el('article.detail', { 'aria-labelledby': 'detail-title', tabindex: '-1' },
        button('btn-back', { onclick: back }, icon('back'), 'All issues'),
        el('header.detail-head', null,
            el('div.detail-words', null,
                el('p.detail-meta', null, badge(issue.level), `${groupName}, ${placeOf(issue, report).toLowerCase()}`),
                el('h2.detail-title', { id: 'detail-title' }, issue.title)),
            button(done ? 'btn-line.is-done' : 'btn-line', { 'aria-pressed': String(done), onclick: () => { store.setDone(report.host, issue.id, !done); refresh(); } }, icon('check'), done ? 'Done' : 'Mark as done')),
        el('div.advice', null,
            el('div.advice-part', null, el('h3.advice-title', null, 'Why it matters'), el('p', null, issue.why)),
            el('div.advice-part', null, el('h3.advice-title', null, 'How to fix it'), el('p', null, issue.fix))),
        issue.code && el('div.code', null,
            el('div.code-head', null, el('span', null, issue.code.file), button('code-copy', { onclick: () => copy(issue.code.code, 'Code copied') }, icon('copy'), 'Copy')),
            el('pre.code-text', { tabindex: '0' }, issue.code.code)),
        shared.length > 0 && el('div.shared', null,
            el('h3.where-title', null, `Fix once: the same on ${total === report.pages.length ? 'every page' : plural(total, 'page')}`),
            el('p.shared-text', null, 'It repeats across the site, so it is in the header, the footer or the theme.'),
            el('ul', null, shared.slice(0, 12).map((one) => el('li.found-one', null, one)), shared.length > 12 && el('li.found-more', null, `and ${shared.length - 12} more`))),
        places.size > 0 && el('div.where-head', null,
            el('h3.where-title', null, issue.site ? 'Where' : shared.length ? `Only on ${plural(places.size, 'page')}` : `Found on ${plural(issue.pages, 'page')}`),
            places.size > 5 && searchBox('Filter addresses…', '', (value) => { words = value; draw(); }),
            places.size > 1 && button('btn-quiet', { onclick: () => copy([...places.keys()].join('\n'), `${plural(places.size, 'address')} copied`) }, icon('copy'), 'Copy addresses')),
        places.size > 0 && list);
}

export function issues(report, route, go) {
    const filter = { level: route.query.get('level') ?? 'all', group: route.query.get('group') ?? 'all', words: '' };
    const view = el('div.view.split');
    const listBox = el('div.list-pane');
    const rows = el('ul.issue-list', { 'aria-label': 'Issues' });
    const segmentBox = el('div.list-levels');
    const detailBox = el('div.detail-pane');
    const progress = el('div.progress');
    let chosen = route.id;

    const matching = () => {
        const words = filter.words.trim().toLowerCase();
        return report.issues.filter((issue) => (filter.group === 'all' || issue.group === filter.group) && (!words || (issue.title + ' ' + issue.why + ' ' + issue.fix).toLowerCase().includes(words)));
    };
    const visible = () => matching().filter((issue) => filter.level === 'all' || issue.level === filter.level);

    const drawProgress = () => {
        const done = report.issues.filter((issue) => store.isDone(report.host, issue.id)).length;
        progress.replaceChildren(
            el('span.progress-text', null, done ? `${done} of ${report.issues.length} done` : `${plural(report.issues.length, 'issue')} to work through`),
            el('span.progress-track', null, el('span.progress-fill', { style: `width:${report.issues.length ? (done / report.issues.length) * 100 : 0}%` })));
    };
    const drawList = () => {
        const inGroup = matching();
        const count = (level) => inGroup.filter((issue) => issue.level === level).length;
        segmentBox.replaceChildren(segments('Level', filter.level, [['all', `All ${inGroup.length}`], ...['error', 'warning', 'tip'].map((level) => [level, mark(level), el('span.segment-word', null, LEVELS[level][1]), ` ${count(level)}`])], (level) => { filter.level = level; drawList(); pickFirst(); }));
        const shown = visible();
        rows.replaceChildren(...shown.map((issue) => {
            const done = store.isDone(report.host, issue.id);
            return el('li', null, el(`a.issue-row${done ? '.is-done' : ''}`, { href: `#issues/${issue.id}`, 'aria-current': issue.id === chosen ? 'true' : undefined, 'data-id': issue.id },
                done ? icon('check') : mark(issue.level),
                el('span.issue-words', null, el('span.issue-title', null, issue.title), el('span.issue-meta', null, `${report.groups.find((group) => group.id === issue.group).name}, ${placeOf(issue, report).toLowerCase()}`)),
                issue.gain > 0 && !done && el('span.gain', null, `+${issue.gain}`)));
        }));
        if (!shown.length) rows.append(el('li.empty', null, report.issues.length ? 'Nothing matches these filters.' : 'Nothing to fix. That is rare.'));
    };
    const drawDetail = () => {
        const issue = report.issues.find((one) => one.id === chosen);
        view.classList.toggle('has-detail', Boolean(route.id) && Boolean(issue));
        detailBox.replaceChildren(issue ? detail(issue, report, { back: () => go('#issues'), refresh: () => { drawProgress(); drawList(); drawDetail(); } }) : el('p.empty', null, 'Choose an issue to see how to fix it.'));
        detailBox.scrollTop = 0;
    };
    const pickFirst = () => {
        const shown = visible();
        if (!shown.some((issue) => issue.id === chosen)) chosen = shown[0]?.id;
        drawList();
        drawDetail();
    };

    // the list is a list of links, so choosing one changes the address without redrawing everything
    rows.addEventListener('click', (event) => {
        const row = event.target.closest('.issue-row');
        if (!row || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        chosen = route.id = row.dataset.id;
        history.pushState(null, '', `#issues/${chosen}`);
        drawList();
        drawDetail();
        if (matchMedia('(max-width: 1099px)').matches) scrollTo(0, 0);
        else rows.querySelector('[aria-current]')?.focus();
    });
    rows.addEventListener('keydown', (event) => {
        const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
        const row = event.target.closest('.issue-row');
        if (!step || !row) return;
        event.preventDefault();
        const all = [...rows.querySelectorAll('.issue-row')];
        all[all.indexOf(row) + step]?.click();
    });

    const groups = el('select.select', { 'aria-label': 'Part of the site', onchange: (event) => { filter.group = event.target.value; pickFirst(); } },
        el('option', { value: 'all' }, 'All parts'), report.groups.map((group) => el('option', { value: group.id, selected: group.id === filter.group }, `${group.name} (${group.issues})`)));
    listBox.append(el('div.list-tools', null, el('div.list-find', null, searchBox('Search issues…', '', (value) => { filter.words = value; pickFirst(); }), groups), segmentBox), progress, rows);
    view.append(listBox, detailBox);
    drawProgress();
    pickFirst();
    return view;
}
