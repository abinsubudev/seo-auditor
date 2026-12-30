import { bars, historyLine, ring } from './charts.js';
import { scoreBerg } from './berg.js';
import { day, el, icon, LEVELS, mark, number, plural, short } from './ui.js';
import { store } from './store.js';

export const placeOf = (issue, report) => (issue.site ? 'Whole site' : issue.pages >= report.pages.length && report.pages.length > 1 ? 'Every page' : plural(issue.pages, 'page'));

function verdict(report) {
    if (report.stopped) return ['Google can’t show this site yet', 'One problem keeps the whole site out of the results. Fix the first one below before anything else.'];
    const first = report.issues.slice(0, 3).length;
    const next = report.reach > report.score ? `Fixing the first ${first === 1 ? 'one' : first} below takes it to ${report.reach}.` : '';
    if (!report.issues.length) return ['Nothing to fix', 'Every check passed. Audit again after your next big change.'];
    if (report.score >= 90) return ['In great shape', next || 'Only small things are left.'];
    if (report.score >= 70) return ['A good base to build on', next];
    if (report.score >= 50) return ['Needs work', next];
    return ['Needs real repair', next];
}

function health(report) {
    const [title, text] = verdict(report);
    const count = (level) => report.issues.filter((issue) => issue.level === level).length;
    const past = store.history(report.host);
    const last = past.at(-2);
    const now = report.issues.map((issue) => issue.id);
    const change = last && report.score - last.score;
    const fixed = last ? last.issues.filter((id) => !now.includes(id)).length : 0;
    const fresh = last ? now.filter((id) => !last.issues.includes(id)).length : 0;

    const stat = (level, value, hash) => el('a.stat', { href: hash }, el('span.stat-value', null, number(value)), el('span.stat-name', null, mark(level), LEVELS[level][1]));
    return el('section.panel.health', { 'aria-label': 'Health' },
        el('div.health-main', null,
            ring(report.score, report.reach),
            el('div.health-words', null, el('h2.health-title', null, title), text && el('p.health-text', null, text))),
        el('div.stats', null, stat('error', count('error'), '#issues?level=error'), stat('warning', count('warning'), '#issues?level=warning'), stat('tip', count('tip'), '#issues?level=tip'), stat('passed', report.passed.length, '#checks?show=passed')),
        last && el('div.since', null,
            historyLine(past),
            el('p.since-text', null, el(`b.since-change.is-${change > 0 ? 'up' : change < 0 ? 'down' : 'same'}`, null, change > 0 ? `Up ${change}` : change < 0 ? `Down ${-change}` : 'Same score'), ` since ${day(last.made)}. ${[fixed && `${fixed} fixed`, fresh && `${fresh} new`].filter(Boolean).join(', ') || 'The same problems as before'}.`)));
}

function fixFirst(report) {
    const first = report.issues.slice(0, 6);
    return el('section.panel', { 'aria-labelledby': 'first-title' },
        el('header.panel-head', null, el('h2.panel-title', { id: 'first-title' }, 'Fix these first'), report.issues.length > 6 && el('a.more', { href: '#issues' }, `All ${report.issues.length}`)),
        first.length
            ? el('ol.first', null, first.map((issue) => el('li', null, el('a.first-row', { href: `#issues/${issue.id}` },
                mark(issue.level),
                el('span.first-words', null, el('span.first-title', null, issue.title), el('span.first-where', null, `${LEVELS[issue.level][0]}, ${placeOf(issue, report).toLowerCase()}`)),
                issue.gain > 0 && el('span.gain', { title: `The score goes up by ${issue.gain} when this is fixed` }, `+${issue.gain}`),
                icon('chevron')))))
            : el('p.empty', null, 'Nothing to fix. That is rare.'));
}

// how many pages make it all the way into the results
function googleView(report) {
    const all = report.pages;
    const open = all.filter((page) => !page.blocked);
    const wanted = open.filter((page) => !page.noindex);
    const own = wanted.filter((page) => !page.elsewhere);
    const lost = (from, to, why) => (from.length > to.length ? `${from.length - to.length} ${why}` : null);
    const row = (name, list, about) => ({ name, count: list.length, level: list.length === all.length ? 'good' : list.length ? 'weak' : 'bad', about });
    return el('section.panel', { 'aria-labelledby': 'google-title' },
        el('header.panel-head', null, el('h2.panel-title', { id: 'google-title' }, 'What Google can show')),
        el('p.big-count', null, el('b', null, number(own.length)), ` of ${plural(all.length, 'page')} can appear in the results`),
        bars([
            row('Pages read', all),
            row('Allowed by robots.txt', open, lost(all, open, 'blocked')),
            row('Not marked noindex', wanted, lost(open, wanted, 'say noindex')),
            row('Canonical points to itself', own, lost(wanted, own, 'sent somewhere else')),
        ], all.length),
        own.length < all.length && el('a.panel-link', { href: '#pages?show=hidden' }, 'See the pages that are left out', icon('chevron')));
}

function parts(report, go) {
    const box = el('div.berg');
    scoreBerg(box, report.groups, (group) => go(`#issues?group=${group}`));
    return el('section.panel.parts', { 'aria-labelledby': 'parts-title' },
        el('header.panel-head', null, el('h2.panel-title', { id: 'parts-title' }, 'Above and below the surface')),
        el('div.water', null, el('span.water-note.is-above', null, 'What visitors see'), el('span.water-note.is-below', null, 'What Google reads'), box));
}

function worstPages(report) {
    const rows = report.pages.filter((page) => page.errors || page.warnings).sort((a, b) => b.errors - a.errors || b.warnings - a.warnings || b.tips - a.tips).slice(0, 5);
    return el('section.panel', { 'aria-labelledby': 'worst-title' },
        el('header.panel-head', null, el('h2.panel-title', { id: 'worst-title' }, 'Pages that need the most work'), el('a.more', { href: '#pages' }, 'All pages')),
        rows.length
            ? el('ul.worst', null, rows.map((page) => el('li', null, el('a.worst-row', { href: `#pages/${encodeURIComponent(page.url)}` },
                el('span.worst-words', null, el('span.worst-title', null, page.title || 'No title'), el('span.worst-path', null, short(page.url, report.host))),
                page.errors > 0 && el('span.count.is-error', { title: plural(page.errors, 'error') }, mark('error'), String(page.errors)),
                page.warnings > 0 && el('span.count.is-warning', { title: plural(page.warnings, 'warning') }, mark('warning'), String(page.warnings)),
                icon('chevron')))))
            : el('p.empty', null, 'No page has an error or a warning.'));
}

export function overview(report, go) {
    return el('div.view', null,
        health(report),
        el('div.row.panels', null, el('div.col-xl-7', null, fixFirst(report)), el('div.col-xl-5', null, parts(report, go))),
        el('div.row.panels', null, el('div.col-xl-7', null, worstPages(report)), el('div.col-xl-5', null, googleView(report))));
}
