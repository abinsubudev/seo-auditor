import { bars } from './charts.js';
import { lighthouse } from './lighthouse.js';
import { el, short, size, time } from './ui.js';

function answers(report) {
    const between = (from, to) => report.pages.filter((page) => page.wait >= from && page.wait < to).length;
    const sorted = report.pages.map((page) => page.wait).sort((a, b) => a - b);
    const middle = sorted[Math.floor(sorted.length / 2)] ?? 0;
    return el('section.panel', { 'aria-labelledby': 'answers-title' },
        el('header.panel-head', null, el('h2.panel-title', { id: 'answers-title' }, 'How fast the server answers')),
        el('p.big-count', null, el('b', null, time(middle)), ' for a typical page'),
        bars([
            { name: 'Under 0.2 s', count: between(0, 200), level: 'good' },
            { name: '0.2 to 0.8 s', count: between(200, 800), level: 'fair' },
            { name: '0.8 to 1.8 s', count: between(800, 1800), level: 'weak' },
            { name: 'Over 1.8 s', count: between(1800, Infinity), level: 'bad' },
        ], report.pages.length));
}

export function speed(report, demo, ask) {
    const slowest = [...report.pages].sort((a, b) => b.wait - a.wait).slice(0, 6);
    const heaviest = [...report.pages].sort((a, b) => b.size - a.size).slice(0, 6);
    const row = (list, value, shown, level) => bars(list.map((one) => ({ name: short(one.url, report.host), count: value(one), shown: shown(value(one)), level: level(value(one)) })));
    return el('div.view', null,
        lighthouse(report, demo, ask),
        el('div.row.panels', null,
            el('div.col-xl-4', null, answers(report)),
            el('div.col-xl-4.col-md-6', null, el('section.panel', { 'aria-labelledby': 'slow-title' }, el('header.panel-head', null, el('h2.panel-title', { id: 'slow-title' }, 'Slowest to answer')), row(slowest, (one) => one.wait, time, (ms) => (ms > 1800 ? 'bad' : ms > 800 ? 'weak' : ms > 200 ? 'fair' : 'good')))),
            el('div.col-xl-4.col-md-6', null, el('section.panel', { 'aria-labelledby': 'heavy-title' }, el('header.panel-head', null, el('h2.panel-title', { id: 'heavy-title' }, 'Largest pages')), row(heaviest, (one) => one.size, size, (bytes) => (bytes > 200000 ? 'bad' : bytes > 100000 ? 'weak' : 'fair'))))));
}
