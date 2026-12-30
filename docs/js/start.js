import { plainBerg } from './berg.js';
import { button, day, el, icon, plural, scoreLevel } from './ui.js';
import { store } from './store.js';

const logo = () => {
    const link = el('a.logo', { href: '#' });
    link.innerHTML = '<svg class="logo-mark" viewBox="0 0 32 32" aria-hidden="true"><path class="logo-tip" d="M7 13l6-9 7 3 5 6z"/><path d="M4 16h25l-6 9-7 5-8-7z" fill="#25B8D9"/></svg>';
    link.append('SEO Auditor');
    return link;
};
export { logo };

/** The first screen: an address, and what was audited before. */
export function start({ onAudit, onSample, onOpen, problem = '', typed = '' }) {
    const field = el('input.ask-url', { id: 'url', type: 'text', inputmode: 'url', autocomplete: 'url', autocapitalize: 'none', spellcheck: 'false', placeholder: 'example.com', required: true, value: typed, 'aria-invalid': problem ? 'true' : undefined, 'aria-describedby': 'ask-problem' });
    const berg = el('div.scene-berg');
    plainBerg(berg);
    const recents = el('ul.recents');
    const drawRecents = () => recents.replaceChildren(...store.reports.slice(0, 4).map((report) => el('li.recent', null,
        button('recent-open', { onclick: () => onOpen(report) }, el(`span.chip.is-${scoreLevel(report.score)}`, null, String(report.score)), el('span.recent-words', null, el('span.recent-host', null, report.host), el('span.recent-day', null, `${plural(report.pages.length, 'page')}, ${day(report.made)}`))),
        button('recent-forget', { 'aria-label': `Remove ${report.host}`, title: 'Remove', onclick: () => { store.forget(report.host); drawRecents(); } }, icon('close')))));
    drawRecents();
    return el('div.scene', null,
        el('div.sea', { 'aria-hidden': 'true' }),
        el('header.scene-top', null, logo(), el('a.scene-link', { href: 'https://github.com/abinsubudev/seo-auditor' }, 'Code on GitHub')),
        berg,
        el('main.scene-in', null,
            el('div.scene-above', null,
                el('h1.scene-title', null, 'See what keeps your site out of Google'),
                el('p.scene-lead', null, 'Reads up to 50 pages, tests every link and shows what to fix first.')),
            el('div.scene-below', null,
                el('form.ask', { onsubmit: (event) => { event.preventDefault(); onAudit(field.value.trim()); } },
                    el('label.hide', { for: 'url' }, 'Website address'), field, button('btn-main.is-large', { type: 'submit' }, 'Audit')),
                el('p.ask-problem', { id: 'ask-problem', role: 'alert' }, problem),
                store.reports.length ? el('h2.recents-title', null, 'Your audits') : el('p.scene-text', null, 'Visitors see titles, headings and pictures. Google also reads what is under the surface: canonicals, robots.txt, the sitemap and links.'),
                recents,
                button('btn-text', { onclick: onSample }, 'See a finished report'))));
}

/** The screen while an audit runs. Answers with a function that takes the events from the server. */
export function working(host, onStop) {
    const berg = el('div.scene-berg');
    const rise = plainBerg(berg);
    rise(0);
    const steps = [['open', 'Open the site'], ['map', 'Read robots.txt and the sitemap'], ['pages', 'Read the pages'], ['links', 'Test links and images'], ['checks', 'Run the checks']];
    const rows = Object.fromEntries(steps.map(([id, name]) => [id, el('li.step', null, el('span.step-dot', { 'aria-hidden': 'true' }), el('span.step-name', null, name), el('span.step-count'))]));
    const latest = el('p.latest');
    const status = el('p.hide', { role: 'status' });
    let at = -1;
    const to = (id) => {
        const next = steps.findIndex(([step]) => step === id);
        if (next <= at) return;
        at = next;
        status.textContent = steps[at][1];
        steps.forEach(([step], i) => { rows[step].className = `step${i < at ? ' is-done' : i === at ? ' is-now' : ''}`; });
        rise([0.03, 0.08, 0.15, 0.6, 0.95][at]);
    };
    to('open');
    const node = el('div.scene.is-working', null,
        el('div.sea', { 'aria-hidden': 'true' }),
        el('header.scene-top', null, logo()),
        berg,
        el('main.scene-in', null,
            el('div.scene-above', null, el('p.scene-lead', null, 'Auditing'), el('h1.scene-title.is-host', null, host)),
            el('div.scene-below', null, el('ol.steps', null, Object.values(rows)), latest, status, button('btn-text', { onclick: onStop }, 'Stop'))));
    const tell = (event) => {
        if (event.type === 'step') to(/robots/.test(event.text) ? 'map' : /Reading pages/.test(event.text) ? 'pages' : /Testing/.test(event.text) ? 'links' : /Checking/.test(event.text) ? 'checks' : 'open');
        if (event.type === 'page') {
            to('pages');
            rows.pages.lastChild.textContent = String(event.done);
            latest.textContent = event.title || event.url;
            rise(0.15 + 0.45 * (event.done / event.most));
        }
        if (event.type === 'links') {
            rows.links.lastChild.textContent = `${event.done} of ${event.most}`;
            latest.textContent = '';
            rise(0.6 + 0.35 * (event.done / event.most));
        }
    };
    return { node, tell };
}
