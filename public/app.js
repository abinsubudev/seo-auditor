const $ = (id) => document.getElementById(id);
const DEMO = window.SEO_DEMO ?? null; // the page on GitHub has no PHP, so it carries one finished report
const LEVELS = { error: ['Error', 'Errors'], warning: ['Warning', 'Warnings'], tip: ['Tip', 'Tips'] };

let report = null;
let running = null;
let group = 'all';
let level = 'all';
let phone = true;

/** Makes an element. Text always goes in as text, because it comes from other people's websites. */
function el(name, className, ...children) {
    const node = document.createElement(name);
    if (className) node.className = className;
    node.append(...children.filter((child) => child !== null && child !== undefined && child !== false));
    return node;
}
const button = (className, text, onClick) => {
    const node = el('button', className, text);
    node.type = 'button';
    node.addEventListener('click', onClick);
    return node;
};
const number = (value) => value.toLocaleString('en-IN');
const plural = (count, word) => `${number(count)} ${word}${count === 1 ? '' : 's'}`;
const size = (bytes) => (bytes >= 1e6 ? `${(bytes / 1e6).toFixed(1)} MB` : bytes >= 1000 ? `${Math.round(bytes / 1000)} KB` : `${bytes} bytes`);
const time = (ms) => (ms >= 1000 ? `${(ms / 1000).toFixed(1)} s` : `${ms} ms`);
const short = (url) => {
    try {
        const { host, pathname, search } = new URL(url);
        const path = decodeURI(pathname + search);
        return host === report?.host ? path : host + path;
    } catch {
        return url;
    }
};

const memory = {
    read(store, key) { try { return JSON.parse(store.getItem(key)); } catch { return null; } },
    write(store, key, value) { try { store.setItem(key, JSON.stringify(value)); } catch { /* full or blocked: only the convenience is lost */ } },
};

function show(state) {
    document.body.className = `is-${state}`;
    if (state !== 'report') Berg.plain($('berg'));
    scrollTo(0, 0);
}

/* the audit */

async function* ask(body, signal) {
    const answer = await fetch('api.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body), signal });
    if (!answer.headers.get('content-type')?.includes('ndjson')) throw new Error('This needs PHP. Open the page through a PHP server, not as a file.');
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

function problem(text) {
    $('problem').textContent = text;
    $('url').setAttribute('aria-invalid', text ? 'true' : 'false');
}

async function audit(url) {
    problem('');
    if (DEMO) return problem('This page is a demo without a server, so it can only show the finished report below. To audit your own site, download the code and run it with PHP.');
    running = new AbortController();
    $('work-host').textContent = url.replace(/^https?:\/\//, '');
    $('work-step').textContent = 'Opening the site';
    $('work-page').textContent = '';
    $('work-fill').style.width = '2%';
    show('work');
    // the ice comes up as the work gets done
    Berg.fill(0);
    const progress = (part) => {
        $('work-fill').style.width = `${Math.max(2, part * 100)}%`;
        Berg.fill(part);
    };
    try {
        let finished = false;
        for await (const event of ask({ do: 'audit', url }, running.signal)) {
            if (event.type === 'step') $('work-step').textContent = event.text;
            if (event.type === 'page') {
                $('work-step').textContent = `Reading page ${event.done}`;
                $('work-page').textContent = event.title || event.url;
                progress((event.done / event.most) * 0.6);
            }
            if (event.type === 'links') progress(0.6 + (event.done / event.most) * 0.4);
            if (event.type === 'problem') throw new Error(event.text);
            if (event.type === 'report') {
                finished = true;
                open(event.report, true);
            }
        }
        if (!finished) throw new Error('The server stopped before the audit was done. Try fewer pages.');
    } catch (error) {
        show('home');
        if (error.name !== 'AbortError') problem(error instanceof TypeError ? 'The server did not answer. Check that PHP is running.' : error.message);
        $('url').focus();
    } finally {
        running = null;
    }
}

/* the report */

function verdict() {
    if (report.stopped) return 'Google can’t show this site yet';
    if (report.score >= 90) return 'In good shape';
    if (report.score >= 70) return 'A good base, with a few things to fix';
    if (report.score >= 50) return 'Needs work before it can do well';
    return 'Needs real repair';
}

function open(next, isNew) {
    report = next;
    group = level = 'all';
    memory.write(sessionStorage, 'seo-auditor', report);
    const past = memory.read(localStorage, 'seo-auditor-scores') ?? {};
    const last = past[report.host];
    show('report');
    Berg.draw($('berg'), report.groups);

    $('host').textContent = report.host;
    $('score').textContent = report.score;
    $('verdict').textContent = verdict();
    const day = new Date(report.made).toLocaleDateString('en-IN', { day: 'numeric', month: 'long', year: 'numeric' });
    let made = `${plural(report.pages.length, 'page')} and ${plural(report.linksTested, 'address')}`.replace('addresss', 'addresses') + ` checked on ${day}.`;
    if (isNew && last && last.score !== report.score) made += ` ${last.score < report.score ? 'Up' : 'Down'} from ${last.score} last time.`;
    $('made').textContent = made;
    if (isNew) memory.write(localStorage, 'seo-auditor-scores', { ...past, [report.host]: { score: report.score } });

    const first = report.issues.filter((issue) => issue.level !== 'tip').slice(0, 3);
    $('first-title').textContent = first.length ? 'Fix these first' : 'Nothing important to fix';
    $('first').replaceChildren(...first.map((issue) => el('li', 'first-item', button('first-button', issue.title, () => jump(issue)), el('span', 'first-where', where(issue)))));

    drawGroups();
    drawIssues();
    drawPages();
    drawLight();
}

const where = (issue) => (issue.site ? 'for the whole site' : issue.pages >= report.pages.length && report.pages.length > 1 ? 'on every page' : `on ${plural(issue.pages, 'page')}`);

function drawGroups() {
    const row = (id, name, about, score) => {
        const node = button('group', '', () => { group = id; level = 'all'; drawGroups(); drawIssues(); });
        node.setAttribute('aria-pressed', String(group === id));
        const words = el('span', 'group-words', el('span', 'group-name', name), el('span', 'group-about', about));
        node.append(words);
        if (score !== null) node.append(el('span', `group-score is-${Berg.level(score)}`, String(score)));
        return node;
    };
    $('groups').replaceChildren(row('all', 'Everything', plural(report.issues.length, 'thing') + ' to fix', null), ...report.groups.map((one) => row(one.id, one.name, one.about, one.score)));
}

function drawIssues() {
    const inGroup = report.issues.filter((issue) => group === 'all' || issue.group === group);
    const count = (name) => inGroup.filter((issue) => issue.level === name).length;
    const choice = (name, text) => {
        const node = button('level', text, () => { level = name; drawIssues(); });
        node.setAttribute('aria-pressed', String(level === name));
        return node;
    };
    $('levels').replaceChildren(choice('all', `All ${inGroup.length}`), ...Object.entries(LEVELS).filter(([name]) => count(name)).map(([name, words]) => choice(name, `${words[1]} ${count(name)}`)));
    const shown = inGroup.filter((issue) => level === 'all' || issue.level === level);
    $('list').replaceChildren(...shown.map(drawIssue));
    if (!shown.length) $('list').append(el('p', 'nothing', group === 'all' ? 'Nothing to fix. That is rare.' : `Nothing to fix in ${report.groups.find((one) => one.id === group).name}.`));
}

function drawIssue(issue) {
    const node = el('details', `issue is-${issue.level}`);
    node.id = `issue-${issue.id}`;
    node.append(el('summary', 'issue-head', el('span', 'issue-level', LEVELS[issue.level][0]), el('span', 'issue-title', issue.title), el('span', 'issue-where', where(issue))));
    const body = el('div', 'issue-body');
    body.append(el('div', 'row',
        el('div', 'col-md-6', el('h3', 'issue-label', 'Why it matters'), el('p', 'issue-text', issue.why)),
        el('div', 'col-md-6', el('h3', 'issue-label', 'How to fix it'), el('p', 'issue-text', issue.fix))));

    // one address with everything found on it
    const places = new Map();
    for (const place of issue.places) places.set(place.url, [...(places.get(place.url) ?? []), ...(place.found ? [place.found] : [])]);
    const list = el('ul', 'places');
    const draw = (all) => {
        const entries = [...places];
        list.replaceChildren(...entries.slice(0, all ? entries.length : 5).map(([url, found]) => {
            const link = el('a', 'place-url', short(url));
            if (/^https?:/.test(url)) link.href = url;
            link.target = '_blank';
            link.rel = 'noreferrer';
            const some = found.slice(0, all ? found.length : 4);
            return el('li', 'place', link, ...some.map((one) => el('code', 'place-found', one)), found.length > some.length && el('span', 'place-more', `and ${found.length - some.length} more here`));
        }));
        const left = entries.length > 5 || entries.some(([, found]) => found.length > 4);
        if (!all && left) list.append(el('li', 'place', button('btn-line', 'Show all', () => draw(true))));
        if (all && issue.more) list.append(el('li', 'place', `${number(issue.more)} more like these.`));
    };
    draw(false);
    body.append(list);
    node.append(body);
    return node;
}

function jump(issue) {
    group = level = 'all';
    drawGroups();
    drawIssues();
    const node = $(`issue-${issue.id}`);
    node.open = true;
    node.scrollIntoView({ block: 'start' });
    node.querySelector('summary').focus({ preventScroll: true });
}

function drawPages() {
    $('pages-note').textContent = report.morePages ? `${number(report.morePages)} more were found but not read. An audit reads ${report.pages.length} pages at most.` : '';
    $('page-rows').replaceChildren(...report.pages.map((page) => {
        const name = button('page-name', page.title || 'No title', () => openPage(page));
        const marks = el('span', 'marks');
        for (const [key, word] of [['errors', 'error'], ['warnings', 'warning'], ['tips', 'tip']]) if (page[key]) marks.append(el('span', `mark is-${word}`, plural(page[key], word)));
        if (!marks.children.length) marks.append('None');
        const cell = (text, className = 'is-number') => el('td', className, text);
        return el('tr', '', el('td', 'page-cell', name, el('span', 'page-path', short(page.url))), el('td', '', marks), cell(number(page.words)), cell(number(page.links)), cell(time(page.wait)), cell(size(page.size)));
    }));
}

// Google cuts a title by its width, not by its letters
const ruler = document.createElement('canvas').getContext('2d');
function cut(text, font, most) {
    ruler.font = font;
    if (ruler.measureText(text).width <= most) return text;
    let end = text.length;
    while (end && ruler.measureText(text.slice(0, end) + ' …').width > most) end--;
    return text.slice(0, end).replace(/\s+\S*$/, '') + ' …';
}

function openPage(page) {
    const box = $('page-box');
    const title = el('h2', 'title', short(page.url));
    title.id = 'page-box-title';
    const fact = (name, value) => el('div', 'fact', el('dt', 'fact-name', name), el('dd', 'fact-value', value));
    const problems = report.issues.filter((issue) => issue.places.some((place) => place.url === page.url));
    box.replaceChildren(el('div', 'page-box-in',
        el('div', 'page-box-head', title, button('btn-line', 'Close', () => box.close())),
        el('h3', 'issue-label', 'How it can look in search results'),
        el('div', 'result', el('span', 'result-url', page.url), el('span', 'result-title', page.title ? cut(page.title, '20px Arial', 580) : 'Google will make up a title'), el('span', 'result-text', page.description ? cut(page.description, '14px Arial', 1080) : 'No description, so Google picks some text from the page.')),
        page.noindex && el('p', 'result-out', 'This page says noindex, so it will not be shown at all.'),
        el('dl', 'facts', fact('Title', plural([...page.title].length, 'letter')), fact('Description', plural([...page.description].length, 'letter')), fact('Canonical', page.canonical || 'None')),
        el('h3', 'issue-label', 'Headings'),
        page.headings.length ? el('ul', 'outline', ...page.headings.map((one) => {
            const row = el('li', `outline-row is-h${one.level}`, el('span', 'outline-level', `h${one.level}`), one.text || '(empty)');
            return row;
        })) : el('p', 'issue-text', 'There are none.'),
        problems.length > 0 && el('h3', 'issue-label', 'To fix on this page'),
        problems.length > 0 && el('ul', 'to-fix', ...problems.map((issue) => el('li', '', button('to-fix-button', issue.title, () => { box.close(); jump(issue); }))))));
    box.showModal();
    box.scrollTop = 0;
}

/* Lighthouse */

function drawLight() {
    $('light-page').replaceChildren(...report.pages.map((page) => {
        const option = el('option', '', short(page.url));
        option.value = page.url;
        return option;
    }));
    $('light-result').replaceChildren();
    if (DEMO?.lighthouse) lightResult(DEMO.lighthouse);
}

function lightResult(result) {
    const ring = (score) => {
        const length = 2 * Math.PI * 44;
        const box = el('div', `ring is-${score === null ? 'none' : score >= 90 ? 'good' : score >= 50 ? 'fair' : 'poor'}`);
        box.innerHTML = `<svg viewBox="0 0 100 100" aria-hidden="true"><circle class="ring-back" cx="50" cy="50" r="44"/><circle class="ring-line" cx="50" cy="50" r="44" stroke-dasharray="${(length * (score ?? 0)) / 100} ${length}" transform="rotate(-90 50 50)"/></svg>`;
        box.append(el('span', 'ring-score', score === null ? 'None' : String(score)));
        return box;
    };
    $('light-result').replaceChildren(
        el('div', 'rings', ...result.scores.map((one) => el('div', 'ring-item', ring(one.score), el('span', 'ring-name', one.name)))),
        el('div', 'row',
            el('div', 'col-md-6', el('h3', 'deep-title', 'Timing'), el('dl', 'timing', ...result.numbers.map((one) => el('div', `timing-row is-${one.level}`, el('dt', '', one.name), el('dd', '', one.value))))),
            el('div', 'col-md-6', el('h3', 'deep-title', 'Biggest things to improve'), result.fixes.length ? el('ul', 'light-fixes', ...result.fixes.map((one) => el('li', 'light-fix', one.title, one.value && el('span', 'light-value', one.value)))) : el('p', 'deep-text', 'Nothing big.'))),
        el('p', 'deep-note', `${short(result.url)} as a ${result.phone ? 'phone' : 'computer'}. ${result.by}, version ${result.version}.`));
}

$('light').addEventListener('submit', async (event) => {
    event.preventDefault();
    const result = $('light-result');
    if (DEMO) return result.prepend(el('p', 'light-wait', 'The demo has no server. This is a saved run.'));
    const go = $('light-go');
    go.disabled = true;
    result.replaceChildren(el('p', 'light-wait', 'Loading the page in a browser and timing it. About half a minute.'));
    try {
        for await (const answer of ask({ do: 'lighthouse', url: $('light-page').value, phone })) {
            if (answer.type === 'problem') throw new Error(answer.text);
            lightResult(answer.result);
        }
    } catch (error) {
        result.replaceChildren(el('p', 'light-wait', error instanceof TypeError ? 'The server did not answer.' : error.message));
    } finally {
        go.disabled = false;
    }
});
document.querySelectorAll('.device').forEach((node) => node.addEventListener('click', () => {
    phone = node.dataset.phone === '1';
    document.querySelectorAll('.device').forEach((one) => one.setAttribute('aria-pressed', String(one === node)));
}));

/* buttons */

function saveCsv() {
    // a cell that starts with = would run as a formula in Excel, and these words come from other websites
    const cell = (value) => {
        const text = /^[=+\-@\t]/.test(value) ? `'${value}` : value;
        return /[",\r\n]/.test(text) ? `"${text.replaceAll('"', '""')}"` : text;
    };
    const rows = [['Level', 'Part', 'Problem', 'Page', 'Found', 'How to fix it']];
    for (const issue of report.issues) for (const place of issue.places) rows.push([LEVELS[issue.level][0], report.groups.find((one) => one.id === issue.group).name, issue.title, place.url, place.found ?? '', issue.fix]);
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob(['\uFEFF' + rows.map((row) => row.map(cell).join(',')).join('\r\n') + '\r\n'], { type: 'text/csv;charset=utf-8' }));
    link.download = `seo-${report.host.replace(/[^\w.-]/g, '-')}.csv`;
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 5000);
}

$('ask').addEventListener('submit', (event) => {
    event.preventDefault();
    audit($('url').value.trim());
});
$('stop').addEventListener('click', () => running?.abort());
$('again').addEventListener('click', () => {
    if (DEMO) { show('home'); return audit(); }
    audit(report.url);
});
$('new').addEventListener('click', () => {
    try { sessionStorage.removeItem('seo-auditor'); } catch { /* nothing was kept */ }
    show('home');
    $('url').value = '';
    $('url').focus();
});
$('csv').addEventListener('click', saveCsv);
$('print').addEventListener('click', () => print());
addEventListener('beforeprint', () => document.querySelectorAll('.issue').forEach((node) => { node.dataset.was = node.open; node.open = true; }));
addEventListener('afterprint', () => document.querySelectorAll('.issue').forEach((node) => { node.open = node.dataset.was === 'true'; }));

$('sample').addEventListener('click', async () => {
    if (DEMO) return open(DEMO.report, false);
    try {
        open(await (await fetch('sample.json')).json(), false);
    } catch {
        problem('The sample report is missing.');
    }
});

const pick = (event) => {
    const piece = event.target.closest('.piece[data-group]');
    if (!piece || !document.body.classList.contains('is-report')) return;
    if (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') return;
    event.preventDefault();
    group = piece.dataset.group;
    level = 'all';
    drawGroups();
    drawIssues();
    $('issues').scrollIntoView({ block: 'start' });
};
$('berg').addEventListener('click', pick);
$('berg').addEventListener('keydown', pick);
$('page-box').addEventListener('click', (event) => { if (event.target === event.currentTarget) event.currentTarget.close(); });

const kept = memory.read(sessionStorage, 'seo-auditor');
if (kept?.issues) open(kept, false);
else show('home');
