import { el, scoreLevel } from './ui.js';

const svg = (markup, viewBox, className, label) => {
    const box = el(`div.${className}`);
    box.innerHTML = `<svg viewBox="${viewBox}" ${label ? `role="img" aria-label="${label}"` : 'aria-hidden="true"'}>${markup}</svg>`;
    return box;
};

/** The score as a ring. The faint part shows where the first fixes would take it. */
export function ring(score, reach = score) {
    const length = 2 * Math.PI * 52;
    const arc = (value, name) => `<circle class="${name}" cx="60" cy="60" r="52" stroke-dasharray="${((length * value) / 100).toFixed(1)} ${length.toFixed(1)}" transform="rotate(-90 60 60)"/>`;
    const box = svg(`<circle class="ring-back" cx="60" cy="60" r="52"/>${reach > score ? arc(reach, 'ring-reach') : ''}${score ? arc(score, 'ring-line') : ''}`, '0 0 120 120', `ring.is-${score === null ? 'none' : scoreLevel(score)}`);
    box.append(el('span.ring-score', null, score === null ? '–' : String(score)));
    return box;
}

/** Scores of earlier audits. */
export function historyLine(past) {
    const width = 220;
    const height = 56;
    const scores = past.map((one) => one.score);
    const low = Math.max(0, Math.min(...scores) - 8);
    const high = Math.min(100, Math.max(...scores) + 8);
    const points = scores.map((score, i) => [6 + (i * (width - 12)) / Math.max(1, scores.length - 1), height - 6 - ((score - low) / Math.max(1, high - low)) * (height - 12)]);
    const line = points.map(([x, y], i) => `${i ? 'L' : 'M'}${x.toFixed(1)} ${y.toFixed(1)}`).join('');
    const [endX, endY] = points.at(-1);
    return svg(`<path class="history-area" d="${line}L${endX.toFixed(1)} ${height}L6 ${height}Z"/><path class="history-line" d="${line}"/><circle class="history-end" cx="${endX.toFixed(1)}" cy="${endY.toFixed(1)}" r="4.500"/>`, `0 0 ${width} ${height}`, 'history', `Scores over ${scores.length} audits: ${scores.join(', ')}`);
}

/** Rows of [name, count, level, detail], drawn as bars against the largest. */
export function bars(rows, most = Math.max(1, ...rows.map((row) => row.count))) {
    return el('ul.bars', null, rows.map((row) => el('li.bar', null,
        el('span.bar-name', null, row.name),
        el('span.bar-count', null, row.shown ?? String(row.count)),
        el('span.bar-track', null, el(`span.bar-fill.is-${row.level}`, { style: `width:${((row.count / most) * 100).toFixed(1)}%` })),
        row.about && el('span.bar-about', null, row.about))));
}
