import { badge, el, icon, mark, scoreLevel, segments } from './ui.js';
import { placeOf } from './overview.js';

/** Everything that was tested, including what is already right. */
export function checks(report, route) {
    let show = route.query.get('show') ?? 'all';
    const tools = el('div');
    const list = el('div');
    const total = report.issues.length + report.passed.length;
    const draw = () => {
        tools.replaceChildren(segments('Show', show, [['all', `All ${total}`], ['failed', `To fix ${report.issues.length}`], ['passed', `Passed ${report.passed.length}`]], (next) => { show = next; draw(); }));
        list.replaceChildren(...report.groups.map((group) => {
            const failed = show === 'passed' ? [] : report.issues.filter((issue) => issue.group === group.id);
            const passed = show === 'failed' ? [] : report.passed.filter((check) => check.group === group.id);
            if (!failed.length && !passed.length) return null;
            return el('section.check-group', { 'aria-labelledby': `check-${group.id}` },
                el('header.check-head', null,
                    el('div.check-words', null, el('h2.check-title', { id: `check-${group.id}` }, group.name), el('p.check-about', null, group.about)),
                    el('span.check-track', { 'aria-hidden': 'true' }, el(`span.bar-fill.is-${scoreLevel(group.score)}`, { style: `width:${group.score}%` })),
                    el('span.check-score', { 'aria-label': `${group.score} out of 100` }, String(group.score))),
                failed.length > 0 && el('ul', null, failed.map((issue) => el('li', null, el('a.check-row', { href: `#issues/${issue.id}` }, badge(issue.level), el('span.check-name', null, issue.title), el('span.check-where', null, placeOf(issue, report)), icon('chevron'))))),
                passed.length > 0 && el('ul.passed', { 'aria-label': 'Passed' }, passed.map((check) => el('li.passed-one', null, mark('passed'), check.title))));
        }).filter(Boolean));
    };
    draw();
    return el('div.view', null, el('div.view-tools', null, tools), list);
}
