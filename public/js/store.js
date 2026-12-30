// What this browser remembers: the last few reports, what was marked as done, and the theme.
const KEY = 'seo-auditor';
const MOST = 6;

const read = () => {
    try {
        return JSON.parse(localStorage.getItem(KEY)) ?? {};
    } catch {
        return {};
    }
};
let data = { reports: [], history: {}, done: {}, dark: false, ...read() };

function write() {
    // when the space runs out, the oldest report goes first
    for (;;) {
        try {
            localStorage.setItem(KEY, JSON.stringify(data));
            return;
        } catch {
            if (data.reports.length < 2) return;
            data.reports.pop();
        }
    }
}

export const store = {
    get reports() { return data.reports; },
    get dark() { return data.dark; },
    set dark(dark) { data.dark = dark; write(); },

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
