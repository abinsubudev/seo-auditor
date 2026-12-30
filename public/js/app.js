import { checks } from './checks.js';
import { issues } from './issues.js';
import { overview } from './overview.js';
import { pages } from './pages.js';
import { speed } from './speed.js';
import { logo, start, working } from './start.js';
import { store } from './store.js';
import { button, dayAndTime, el, icon, LEVELS, plural, save, scoreLevel, toast } from './ui.js';

const DEMO = window.SEO_DEMO ?? null; // the page on GitHub has no PHP, so it carries one finished report
const VIEWS = { overview: 'Overview', issues: 'Issues', pages: 'Pages', checks: 'Checks', speed: 'Speed' };
const app = document.getElementById('app');

let report = null;
let running = null;
let main = null;

/* the server */

async function* ask(body, signal) {
    const answer = await fetch('api.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body), signal });
    if (!answer.headers.get('content-type')?.includes('ndjson')) throw new Error('This needs PHP. Open it through a PHP server, not as a file.');
    const reader = answer.body.pipeThrough(new TextDecoderStream()).getReader();
    let rest = '';
    for (;;) {
        const { value, done } = await reader.read();
        rest += value ?? '';
        const lines = rest.split('\n');
        rest = lines.pop();
        for (const line of lines) if (line.trim()) yield JSON.parse(line);
        if (done) return;
    }
}

async function audit(url) {
    // the page on GitHub hands the address to the real tool
    if (DEMO?.live) return location.assign(`${DEMO.live}?url=${encodeURIComponent(url)}`);
    if (DEMO) return home('This is a demo without a server, so it can only show the finished report. To audit your own site, download the code and run it with PHP.', url);
    running?.abort();
    const control = (running = new AbortController());
    const { node, tell } = working(url.replace(/^https?:\/\//, '').replace(/\/$/, ''), () => control.abort());
    app.replaceChildren(node);
    main = null;
    try {
        for await (const event of ask({ do: 'audit', url }, control.signal)) {
            tell(event);
            if (event.type === 'problem') throw new Error(event.text);
            if (event.type === 'report') {
                store.add(event.report);
                return open(event.report);
            }
        }
        throw new Error('The server stopped before the audit was done. Try again.');
    } catch (error) {
        if (error.name === 'AbortError') home('', url);
        else home(error instanceof TypeError ? 'The server did not answer. Check that PHP is running.' : error.message, url);
    } finally {
        if (running === control) running = null;
    }
}

/* screens */

function home(problem = '', typed = '') {
    report = main = null;
    history.replaceState(null, '', location.pathname);
    document.title = 'SEO Auditor: see what keeps a website out of Google';
    app.replaceChildren(start({ onAudit: audit, onOpen: open, onSample: sample, problem, typed }));
    if (typed || matchMedia('(pointer: fine)').matches) document.getElementById('url').focus({ preventScroll: true });
}

async function sample() {
    if (DEMO) return open(DEMO.report);
    try {
        open(await (await fetch('sample.json')).json());
    } catch {
        home('The sample report is missing.');
    }
}

function open(next) {
    report = next;
    history.pushState(null, '', '#overview');
    shell();
    draw();
}

const go = (hash) => {
    history.pushState(null, '', hash);
    draw();
};

/** #issues/title-missing?level=error becomes { view, id, query }. */
function route() {
    const [path, query] = location.hash.slice(1).split('?');
    const [view, id] = path.split('/');
    let name;
    try { name = id && decodeURIComponent(id); } catch { name = undefined; }
    return { view: Object.hasOwn(VIEWS, view) ? view : 'overview', id: name, query: new URLSearchParams(query) };
}

function menu(label, name, items) {
    const list = el('div.menu', { role: 'menu', hidden: true }, items.map(([iconName, text, about, run, phone]) => button(phone ? 'menu-item.is-phone' : 'menu-item', { role: 'menuitem', onclick: () => { close(); run(); } }, icon(iconName), el('span', null, el('b', null, text), about))));
    const toggle = button('btn-line', { 'aria-label': `${label} and more`, 'aria-haspopup': 'menu', 'aria-expanded': 'false', onclick: () => (list.hidden ? show() : close()) }, el('span.menu-wide', null, icon(name), label, icon('down')), el('span.menu-phone', null, icon('dots'), el('span.btn-word', null, 'More')));
    const box = el('div.menu-box', null, toggle, list);
    const away = (event) => { if (!box.contains(event.target)) close(); };
    const keys = (event) => {
        const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
        if (event.key === 'Escape') { close(); toggle.focus(); }
        if (!step) return;
        event.preventDefault();
        const all = [...list.children].filter((one) => one.offsetParent);
        all[(all.indexOf(document.activeElement) + step + all.length) % all.length].focus();
    };
    function show() {
        list.hidden = false;
        toggle.setAttribute('aria-expanded', 'true');
        list.firstChild.focus();
        addEventListener('pointerdown', away);
        box.addEventListener('keydown', keys);
    }
    function close() {
        list.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
        removeEventListener('pointerdown', away);
        box.removeEventListener('keydown', keys);
    }
    return box;
}

function csv() {
    // a cell that starts with = would run as a formula in Excel, and these words come from other websites
    const cell = (value) => {
        const text = /^[=+\-@\t]/.test(value) ? `'${value}` : value;
        return /[",\r\n]/.test(text) ? `"${text.replaceAll('"', '""')}"` : text;
    };
    const rows = [['Level', 'Part', 'Problem', 'Page', 'Found', 'How to fix it']];
    for (const issue of report.issues) for (const place of issue.places) rows.push([LEVELS[issue.level][0], report.groups.find((group) => group.id === issue.group).name, issue.title, place.url, place.found ?? '', issue.fix]);
    return '\uFEFF' + rows.map((row) => row.map(cell).join(',')).join('\r\n') + '\r\n';
}

function shell() {
    const file = `seo-${report.host.replace(/[^\w.-]/g, '-')}`;
    const theme = button('side-link', { onclick: () => { store.dark = !store.dark; paint(); } });
    const paint = () => {
        document.body.classList.toggle('is-dark', store.dark);
        theme.replaceChildren(icon(store.dark ? 'sun' : 'moon'), el('span', null, store.dark ? 'Light mode' : 'Dark mode'));
    };
    paint();
    const others = store.reports.filter((one) => one.host !== report.host).slice(0, 4);
    const home_ = logo();
    home_.addEventListener('click', (event) => { event.preventDefault(); home(); });
    main = el('main.main', { id: 'main', tabindex: '-1' });
    app.replaceChildren(el('div.shell', null,
        el('a.skip', { href: '#main', onclick: (event) => { event.preventDefault(); main.focus(); } }, 'Skip to the report'),
        el('aside.side', null,
            home_,
            el('nav.nav', { 'aria-label': 'Report' }, Object.entries(VIEWS).map(([id, name]) => el('a.nav-link', { href: `#${id}`, 'data-view': id }, icon(id), el('span.nav-name', null, name), id === 'issues' && report.issues.length > 0 && el('span.nav-count', null, String(report.issues.length)), id === 'pages' && el('span.nav-count', null, String(report.pages.length))))),
            others.length > 0 && el('div.side-recents', null, el('h2.side-title', null, 'Other audits'), others.map((one) => button('side-recent', { onclick: () => open(one) }, el(`span.chip.is-${scoreLevel(one.score)}`, null, String(one.score)), el('span.side-host', null, one.host)))),
            el('div.side-end', null, button('side-link', { onclick: () => home() }, icon('plus'), el('span', null, 'New audit')), theme)),
        el('div.work', null,
            el('header.bar', null,
                el('div.bar-words', null, el('h1.bar-host', null, report.host), el('p.bar-made', null, `${plural(report.pages.length, 'page')} and ${plural(report.linksTested, 'address')} checked, ${dayAndTime(report.made)}`)),
                el('div.bar-buttons', null,
                    menu('Export', 'download', [
                        ['pages', 'Spreadsheet', 'Every problem and page, as CSV', () => { save(csv(), `${file}.csv`, 'text/csv;charset=utf-8'); toast('Spreadsheet saved'); }],
                        ['json', 'JSON', 'The whole report, for other tools', () => { save(JSON.stringify(report, null, 2), `${file}.json`, 'application/json'); toast('JSON saved'); }],
                        ['print', 'Print or PDF', 'A clean copy for a client', printReport],
                        // the sidebar holds these two, and phones have no sidebar
                        ['plus', 'New audit', 'Check another website', () => home(), true],
                        ['moon', 'Dark or light', 'Change the colours', () => { store.dark = !store.dark; paint(); }, true],
                    ]),
                    button('btn-main', { 'aria-label': 'Audit again', onclick: () => audit(report.url) }, icon('again'), el('span.btn-word', null, 'Audit again')))),
            main)));
}

/** A paper version: the score, then every problem with its fix. */
function printReport() {
    const paper = el('div.paper', null,
        el('h1', null, `SEO audit of ${report.host}`),
        el('p', null, `${report.score} out of 100. ${plural(report.pages.length, 'page')} checked on ${dayAndTime(report.made)}. ${plural(report.issues.length, 'problem')}, ${report.passed.length} checks passed.`),
        report.groups.map((group) => el('p.paper-score', null, el('span', null, group.name), el('b', null, String(group.score)))),
        report.issues.map((issue) => el('section.paper-issue', null,
            el('h2', null, `${LEVELS[issue.level][0]}: ${issue.title}`), el('p', null, issue.why), el('p', null, el('b', null, 'Fix: '), issue.fix),
            el('ul', null, issue.places.slice(0, 12).map((place) => el('li', null, place.url, place.found ? `: ${place.found.slice(0, 160)}` : '')), issue.places.length + issue.more > 12 && el('li', null, `and ${issue.places.length + issue.more - 12} more`)))));
    document.body.append(paper);
    addEventListener('afterprint', () => paper.remove(), { once: true });
    print();
}

function draw() {
    if (!report) return;
    if (!main) shell();
    const at = route();
    document.title = `${VIEWS[at.view]}, ${report.host} | SEO Auditor`;
    for (const link of document.querySelectorAll('.nav-link')) {
        if (link.dataset.view === at.view) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
    }
    const view = { overview: () => overview(report, go), issues: () => issues(report, at, go), pages: () => pages(report, at, go), checks: () => checks(report, at), speed: () => speed(report, DEMO, ask) }[at.view]();
    main.replaceChildren(view);
    scrollTo(0, 0);
}

addEventListener('popstate', () => {
    if (location.hash && report) draw();
    else if (!running && !location.hash) home();
});
addEventListener('keydown', (event) => {
    const typing = event.target.closest?.('input, select, textarea, dialog');
    if (event.key !== '/' || typing || event.ctrlKey || event.metaKey) return;
    const search = document.querySelector('.view .search-input');
    if (!search) return;
    event.preventDefault();
    search.focus();
});

const asked = new URLSearchParams(location.search).get('url');
if (asked && !DEMO) {
    history.replaceState(null, '', location.pathname);
    audit(asked);
// a refresh opens the same report again
} else if (location.hash && store.reports[0]) {
    report = store.reports[0];
    shell();
    draw();
} else home();
