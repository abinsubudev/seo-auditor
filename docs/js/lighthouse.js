import { ring } from './charts.js';
import { store } from './store.js';
import { button, copy, dayAndTime, el, icon, segments, short } from './ui.js';

const KEY_PAGE = 'https://developers.google.com/speed/docs/insights/v5/get-started';
const seconds = (ms) => `${(ms / 1000).toFixed(1)} s`;

/** Two ways to get Lighthouse going. The first needs no account. */
function setup(problem, onKey) {
    const command = 'npm install';
    const input = el('input.setup-input', { id: 'pagespeed-key', type: 'password', autocomplete: 'off', spellcheck: 'false', required: true });
    const form = el('form.setup-form', null, el('label.setup-label', { for: 'pagespeed-key' }, 'PageSpeed key'), el('div.setup-row', null, input, el('button.btn-main', { type: 'submit' }, 'Save and run')));
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        onKey(input.value.trim());
    });
    return el('div.setup', null,
        el('p.setup-lead', null, problem === 'Lighthouse is not set up yet.' ? 'Lighthouse needs one of these before its first run.' : problem),
        el('div.row', null,
            el('div.col-lg-6.setup-way', null,
                el('h3.light-title', null, 'Run it on this computer'),
                el('p', null, 'No account needed. You need Chrome and Node.js 22.19 or newer. Open a terminal in the project folder and type:'),
                el('div.setup-command', null, el('code', null, command), button('code-copy', { onclick: () => copy(command, 'Command copied') }, icon('copy'), 'Copy')),
                el('p.setup-note', null, 'It also tests sites that are not online yet.')),
            el('div.col-lg-6.setup-way', null,
                el('h3.light-title', null, 'Or let Google run it'),
                el('p', null, el('a.setup-link', { href: KEY_PAGE, target: '_blank', rel: 'noreferrer' }, 'Get a free key from Google', icon('out')), ' and paste it here. It is kept in this browser.'),
                form)));
}

/** A finished page in the shape of the screen it was tested on. */
function screen(found) {
    if (!found.picture) return null;
    return el(`div.device.is-${found.phone ? 'phone' : 'computer'}`, null, el('img.device-picture', { src: found.picture, alt: `The page on a ${found.phone ? 'phone' : 'computer'} when it finished loading` }));
}

/** Where a time falls between good and slow. */
function timing(one) {
    const words = { good: 'Good', fair: 'Could be faster', poor: 'Slow' }[one.level];
    return el('div.timing-row', null,
        el('dt.timing-name', null, one.name),
        el(`dd.timing-value.is-${one.level}`, null, one.value, el('span.timing-word', null, words)),
        el('dd.timing-scale', { 'aria-hidden': 'true' }, el('span.timing-good'), el('span.timing-fair'), el('span.timing-poor'), el('span.timing-pin', { style: `left:${Math.min(98, Math.max(1, 100 - one.score))}%` })));
}

function filmstrip(found) {
    if (found.frames.length < 2) return null;
    return el('div.film', null,
        el('h3.light-title', null, 'How it loads'),
        el('ol.film-frames', { tabindex: '0', 'aria-label': 'Screenshots while the page loads' }, found.frames.map((one) => el('li.film-frame', null, el('img.film-picture', { src: one.picture, alt: `After ${seconds(one.at)}` }), el('span.film-time', { 'aria-hidden': 'true' }, seconds(one.at))))));
}

function fix(one) {
    return el('details.light-fix', null,
        el('summary.light-fix-head', null, el('span.light-fix-title', null, one.title), one.value && el('span.light-value', null, one.value), icon('down')),
        el('div.light-fix-body', null,
            one.about && el('p', null, one.about),
            one.places.length > 0 && el('ul', null, one.places.map((place) => el('li.found-one', null, place)), one.more > 0 && el('li.found-more', null, `and ${one.more} more`))));
}

function fixes(found) {
    if (!found.fixes.length) return el('p', null, 'Nothing to improve. Every check passed.');
    let group = 'all';
    const box = el('div.light-fixes');
    const draw = () => {
        const count = (name) => found.fixes.filter((one) => one.group === name).length;
        const names = found.scores.map((one) => one.name).filter(count);
        box.replaceChildren(
            el('div.light-fixes-head', null,
                el('h3.light-title', null, 'What to improve'),
                names.length > 1 && segments('Show', group, [['all', `All ${found.fixes.length}`], ...names.map((name) => [name, `${name} ${count(name)}`])], (next) => { group = next; draw(); })),
            el('div', null, found.fixes.filter((one) => group === 'all' || one.group === group).map(fix)));
    };
    draw();
    return box;
}

function outcome(found, before, demo) {
    return el('div', null,
        el('div.light-top', null,
            screen(found),
            el('div.light-numbers', null,
                el('div.light-scores', null, found.scores.map((one, i) => {
                    const change = before && one.score !== null && before[i] !== null ? one.score - before[i] : 0;
                    return el('div.light-score', null, ring(one.score), el('span', null, one.name), change !== 0 && el(`span.light-change.is-${change > 0 ? 'up' : 'down'}`, null, `${change > 0 ? 'Up' : 'Down'} ${Math.abs(change)}`));
                })),
                el('dl.timing', null, found.numbers.map(timing)))),
        filmstrip(found),
        fixes(found),
        el('p.light-by', null, `${found.by}, version ${found.version}, ${dayAndTime(found.made)}${demo ? '. A saved run, because the demo has no server.' : ''}`));
}

/** The panel on the speed screen. A demo has no server, so it shows a saved run. */
export function lighthouse(report, demo, ask) {
    let phone = true;
    let page = report.pages[0]?.url;
    let state = null; // null, 'running' or an Error
    const saved = demo?.lighthouse && demo.report.host === report.host ? demo.lighthouse : null;
    const found = () => store.light(page, phone) ?? (saved && phone && page === report.pages[0].url ? { result: saved, before: null } : null);

    const result = el('div.light-result', { 'aria-live': 'polite' });
    const device = el('div');
    const run = button('btn-main', { onclick: () => start() }, 'Run Lighthouse');

    const draw = () => {
        device.replaceChildren(segments('Test as', phone, [[true, icon('phone'), 'Phone'], [false, icon('computer'), 'Computer']], (next) => { phone = next; if (state !== 'running') state = null; draw(); }));
        run.disabled = state === 'running';
        run.textContent = state === 'running' ? 'Running…' : found() ? 'Run again' : 'Run Lighthouse';
        if (state === 'running') result.replaceChildren(waiting());
        else if (state?.kind === 'setup') result.replaceChildren(setup(state.message, (key) => { store.key = key; start(); }));
        else if (state?.kind === 'away') result.replaceChildren(el('p.light-start', null, state.message), el('a.btn-line.light-away', { href: `https://pagespeed.web.dev/analysis?url=${encodeURIComponent(page)}`, target: '_blank', rel: 'noreferrer' }, 'Test it on PageSpeed Insights', icon('out')));
        else if (state) result.replaceChildren(el('p.light-problem', null, state.message));
        else if (found()) result.replaceChildren(outcome(found().result, found().before, demo));
        else result.replaceChildren(el('p.light-start', null, 'Lighthouse is Google’s own test. It loads one page the way a visitor does and measures how it feels.'));
    };

    /** Counts the seconds, so a long run doesn't look stuck. */
    const waiting = () => {
        const clock = el('span.light-clock', { 'aria-hidden': 'true' }, '0 s');
        const began = Date.now();
        const timer = setInterval(() => {
            if (!clock.isConnected) return clearInterval(timer);
            clock.textContent = `${Math.round((Date.now() - began) / 1000)} s`;
        }, 1000);
        return el('div.light-wait', null, el('span.spinner', { 'aria-hidden': 'true' }), el('p', null, `Loading ${short(page, report.host)} on a ${phone ? 'slow phone' : 'computer'} and timing it. This takes up to a minute.`), clock);
    };

    const start = async () => {
        if (demo) {
            state = new Error('This online demo has no server, so it only has one saved run: the home page on a phone.');
            return draw();
        }
        state = 'running';
        draw();
        const wanted = [page, phone];
        try {
            for await (const answer of ask({ do: 'lighthouse', url: page, phone, key: store.key })) {
                if (answer.type === 'problem') {
                    if (answer.kind === 'setup') store.key = '';
                    throw Object.assign(new Error(answer.text), { kind: answer.kind });
                }
                store.addLight(...wanted, answer.result);
            }
            state = null;
        } catch (error) {
            state = error instanceof TypeError ? new Error('The server did not answer.') : error;
        }
        draw();
    };

    draw();
    return el('section.panel', { 'aria-labelledby': 'light-title' },
        el('header.panel-head', null, el('h2.panel-title', { id: 'light-title' }, 'Lighthouse')),
        el('div.light-tools', null,
            el('select.select', { 'aria-label': 'Page to test', onchange: (event) => { page = event.target.value; if (state !== 'running') state = null; draw(); } }, report.pages.map((one) => el('option', { value: one.url }, short(one.url, report.host)))),
            device, run),
        result);
}
