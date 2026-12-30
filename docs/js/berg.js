// The iceberg. The three parts above the water are what visitors see, the five below are what
// search engines read. Trouble greys the ice and cracks it. The picture comes from art/iceberg.frag.
import { scoreLevel } from './ui.js';

const PICTURE = 'ice/iceberg.webp';
const PARTS = {
    titles: { area: [[40, 215], [40, 0], [300, 0], [330, 103], [318, 215]], words: [246, 152], cracks: [[318, 215], [330, 103], [196, 215]] },
    headings: { area: [[300, 0], [470, 0], [452, 118], [440, 215], [318, 215], [330, 103]], words: [388, 128], cracks: [[330, 103], [440, 215], [452, 118], [318, 215]] },
    images: { area: [[470, 0], [730, 0], [730, 215], [440, 215], [452, 118]], words: [526, 160], cracks: [[452, 118], [590, 215], [440, 215]] },
    links: { area: [[40, 215], [318, 215], [300, 345], [40, 440]], words: [210, 294], cracks: [[318, 215], [300, 345], [170, 215]] },
    canonical: { area: [[318, 215], [440, 215], [446, 340], [372, 440], [300, 345]], words: [374, 312], cracks: [[318, 215], [446, 340], [372, 440], [300, 345], [440, 215]] },
    index: { area: [[440, 215], [730, 215], [730, 470], [446, 340]], words: [568, 292], cracks: [[440, 215], [446, 340], [612, 215]] },
    speed: { area: [[40, 440], [300, 345], [372, 440], [370, 620], [40, 620]], words: [252, 472], cracks: [[300, 345], [372, 440], [172, 392]] },
    access: { area: [[372, 440], [446, 340], [730, 470], [730, 620], [370, 620]], words: [500, 476], cracks: [[372, 440], [446, 340], [592, 407]] },
};

const path = (points) => points.map(([x, y], i) => `${i ? 'L' : 'M'}${x.toFixed(1)} ${y.toFixed(1)}`).join('');
const picture = (more = '') => `<image href="${PICTURE}" width="760" height="620" ${more}/>`;

// a crack runs in from an edge, forks once, and stops before the words
function crack([x, y], [cx, cy], random) {
    const main = [[x, y]];
    for (let i = 1; i <= 6; i++) {
        const part = (0.5 * i) / 6;
        main.push([x + (cx - x) * part + (random() - 0.5) * 16, y + (cy - y) * part + (random() - 0.5) * 16]);
    }
    const [fx, fy] = main[3];
    const side = random() > 0.5 ? 1 : -1;
    return path(main) + path([[fx, fy], [fx + (main[6][0] - fx) * 0.6 - side * 18, fy + (main[6][1] - fy) * 0.6 + side * 12]]);
}

/** Just the ice. Returns a function that shows it from the bottom up, from 0 to 1. */
export function plainBerg(box) {
    box.innerHTML = `<svg viewBox="0 0 760 620" aria-hidden="true"><clipPath id="risen"><rect id="rise" width="760" height="620"/></clipPath>${picture('class="ghost"')}${picture('clip-path="url(#risen)"')}</svg>`;
    return (part) => box.querySelector('#rise').setAttribute('y', (600 - part * 580).toFixed(1));
}

export function scoreBerg(box, groups, onPick) {
    let state = 41;
    const random = () => (state = (state * 16807) % 2147483647) / 2147483647;
    const parts = groups.map((group) => ({ ...PARTS[group.id], ...group, level: scoreLevel(group.score) }));
    const each = (draw) => parts.map(draw).join('');
    box.innerHTML = `<svg viewBox="40 14 690 596" role="group" aria-label="Score of each part">
        <mask id="ice" style="mask-type:alpha">${picture()}</mask>
        <g mask="url(#ice)">${picture()}
            ${each((part) => `<path class="tint is-${part.level}" d="${path(part.area)}Z"/>${part.level === 'bad' ? `<path class="shade" d="${path(part.area)}Z"/>` : ''}`)}
            ${each((part) => `<path class="edge" d="${path(part.area)}Z"/>`)}
            ${each((part) => part.cracks.slice(0, Math.ceil(part.issues / 1.5)).map((from) => crack(from, part.words, random)).map((line) => `<path class="crack-light" d="${line}"/><path class="crack" d="${line}"/>`).join(''))}
        </g>
        <g mask="url(#ice)">${each((part) => `<g class="piece" data-group="${part.id}" role="button" tabindex="0" aria-label="${part.name}, ${part.score} out of 100, ${part.issues} to fix"><path class="piece-face" d="${path(part.area)}Z"/><text class="piece-name" x="${part.words[0]}" y="${part.words[1] - 10}">${part.name}</text><text class="piece-score" x="${part.words[0]}" y="${part.words[1] + 25}">${part.score}</text></g>`)}</g>
    </svg>`;
    const pick = (event) => {
        const piece = event.target.closest('.piece');
        if (!piece || (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ')) return;
        event.preventDefault();
        onPick(piece.dataset.group);
    };
    box.onclick = pick;
    box.onkeydown = pick;
}
