import { bars, ring } from './charts.js';
import { button, el, icon, segments, short, size, time } from './ui.js';

const RESULTS = new Map(); // kept while the page is open, so changing views doesn't lose a run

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
    let phone = true;
    let page = report.pages[0]?.url;
    let state = null; // null, 'running' or an Error
    const key = () => `${page} ${phone}`;
    if (demo?.lighthouse && demo.report.host === report.host) RESULTS.set(`${report.pages[0].url} true`, demo.lighthouse);
    const result = el('div.light-result', { 'aria-live': 'polite' });
    const device = el('div');
    const run = button('btn-main', { onclick: () => start() }, 'Run Lighthouse');

    const draw = () => {
        device.replaceChildren(segments('Test as', phone, [[true, icon('phone'), 'Phone'], [false, icon('computer'), 'Computer']], (next) => { phone = next; state = null; draw(); }));
        run.disabled = state === 'running';
        run.textContent = state === 'running' ? 'Running…' : RESULTS.has(key()) ? 'Run again' : 'Run Lighthouse';
        const found = RESULTS.get(key());
        if (state === 'running') result.replaceChildren(el('div.light-wait', null, el('span.spinner', { 'aria-hidden': 'true' }), el('p', null, 'Loading the page in a real browser and timing it. This takes about half a minute.')));
        else if (state) result.replaceChildren(el('p.light-problem', null, state.message));
        else if (!found) result.replaceChildren(el('p.light-start', null, 'Lighthouse is Google’s own test. It loads one page the way a visitor does and measures how it feels.'));
        else {
            result.replaceChildren(
                el('div.light-scores', null, found.scores.map((one) => el('div.light-score', null, ring(one.score), el('span', null, one.name)))),
                el('div.row', null,
                    el('div.col-md-6', null, el('h3.light-title', null, 'Timing'), el('dl.timing', null, found.numbers.map((one) => el('div.timing-row', null, el('dt', null, one.name), el(`dd.is-${one.level}`, null, one.value))))),
                    el('div.col-md-6', null, el('h3.light-title', null, 'Biggest things to improve'), found.fixes.length ? el('ul.light-fixes', null, found.fixes.map((one) => el('li.light-fix', null, el('span', null, one.title), one.value && el('span.light-value', null, one.value)))) : el('p', null, 'Nothing big.'))),
                el('p.light-by', null, `${found.by}, version ${found.version}${demo ? '. A saved run, because the demo has no server.' : '.'}`));
        }
    };
    const start = async () => {
        if (demo) {
            state = new Error('The demo has no server, so it only has the saved phone result for the home page.');
            return draw();
        }
        state = 'running';
        draw();
        const wanted = key();
        try {
            for await (const answer of ask({ do: 'lighthouse', url: page, phone })) {
                if (answer.type === 'problem') throw new Error(answer.text);
                RESULTS.set(wanted, answer.result);
            }
            state = null;
        } catch (error) {
            state = error instanceof TypeError ? new Error('The server did not answer.') : error;
        }
        draw();
    };
    draw();

    const slowest = [...report.pages].sort((a, b) => b.wait - a.wait).slice(0, 6);
    const heaviest = [...report.pages].sort((a, b) => b.size - a.size).slice(0, 6);
    const row = (list, value, shown, level) => bars(list.map((one) => ({ name: short(one.url, report.host), count: value(one), shown: shown(value(one)), level: level(value(one)) })));
    return el('div.view', null,
        el('section.panel', { 'aria-labelledby': 'light-title' },
            el('header.panel-head', null, el('h2.panel-title', { id: 'light-title' }, 'Lighthouse')),
            el('div.light-tools', null,
                el('select.select', { 'aria-label': 'Page to test', onchange: (event) => { page = event.target.value; state = null; draw(); } }, report.pages.map((one) => el('option', { value: one.url }, short(one.url, report.host)))),
                device, run),
            result),
        el('div.row.panels', null,
            el('div.col-xl-4', null, answers(report)),
            el('div.col-xl-4.col-md-6', null, el('section.panel', { 'aria-labelledby': 'slow-title' }, el('header.panel-head', null, el('h2.panel-title', { id: 'slow-title' }, 'Slowest to answer')), row(slowest, (one) => one.wait, time, (ms) => (ms > 1800 ? 'bad' : ms > 800 ? 'weak' : ms > 200 ? 'fair' : 'good')))),
            el('div.col-xl-4.col-md-6', null, el('section.panel', { 'aria-labelledby': 'heavy-title' }, el('header.panel-head', null, el('h2.panel-title', { id: 'heavy-title' }, 'Largest pages')), row(heaviest, (one) => one.size, size, (bytes) => (bytes > 200000 ? 'bad' : bytes > 100000 ? 'weak' : 'fair'))))));
}
