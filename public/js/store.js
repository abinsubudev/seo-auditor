// What this browser remembers: the last few reports and Lighthouse runs, what was marked as done, and the theme.
const KEY = 'seo-auditor';
const MOST = 6;

const read = () => {
    try {
        return JSON.parse(localStorage.getItem(KEY)) ?? {};
    } catch {
        return {};
    }
};
let data = { reports: [], history: {}, done: {}, light: [], key: '', dark: false, ...read() };

function write() {
    // when the space runs out, the oldest report goes first
    for (;;) {
        try {
            localStorage.setItem(KEY, JSON.stringify(data));
            return;
        } catch {
            if (data.light.length > 1) data.light.pop();
            else if (data.reports.length > 1) data.reports.pop();
            else return;
        }
    }
}

export const store = {
    get reports() { return data.reports; },
    get dark() { return data.dark; },
    set dark(dark) { data.dark = dark; write(); },

    /** The key for PageSpeed Insights, if the visitor typed one. */
    get key() { return data.key; },
    set key(key) { data.key = key; write(); },

    /** The last run of a page, with the scores of the run before it. */
    light: (url, phone) => data.light.find((one) => one.url === url && one.result.phone === phone) ?? null,
    addLight(url, phone, result) {
        const last = this.light(url, phone);
        data.light = [{ url, result, before: last?.result.scores.map((one) => one.score) ?? null }, ...data.light.filter((one) => one !== last)].slice(0, MOST);
        write();
    },

    /** Keeps the report and answers with the one before it, for the comparison. */
    add(report) {
        const before = data.reports.find((one) => one.host === report.host) ?? null;
        data.reports = [report, ...data.reports.filter((one) => one.host !== report.host)].slice(0, MOST);
        const past = data.history[report.host] ?? [];
        data.history[report.host] = [...past, { score: report.score, made: report.made, issues: report.issues.map((one) => one.id) }].slice(-12);
        data.done[report.host] = [];
        write();
        return before;
    },
    forget(host) {
        data.reports = data.reports.filter((one) => one.host !== host);
        delete data.history[host];
        delete data.done[host];
        data.light = data.light.filter((one) => new URL(one.url).host !== host);
        write();
    },
    history: (host) => data.history[host] ?? [],
    isDone: (host, id) => (data.done[host] ?? []).includes(id),
    setDone(host, id, done) {
        const rest = (data.done[host] ?? []).filter((one) => one !== id);
        data.done[host] = done ? [...rest, id] : rest;
        write();
    },
};
