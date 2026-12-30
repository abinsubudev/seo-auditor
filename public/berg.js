// The iceberg. Each part of the ice is one part of the report: the three above the water are what
// visitors see, the five below are what search engines read. Trouble greys the ice and cracks it.
// The picture itself is rendered from art/iceberg.frag.
const Berg = (() => {
    const PICTURE = 'ice/iceberg.webp';
    const PARTS = {
        titles: { area: [[40, 215], [40, 0], [300, 0], [330, 103], [318, 215]], words: [246, 152], cracks: [[318, 215], [330, 103], [196, 215]] },
        headings: { area: [[300, 0], [470, 0], [452, 118], [440, 215], [318, 215], [330, 103]], words: [386, 134], cracks: [[330, 103], [440, 215], [452, 118], [318, 215]] },
        images: { area: [[470, 0], [730, 0], [730, 215], [440, 215], [452, 118]], words: [524, 160], cracks: [[452, 118], [590, 215], [440, 215]] },
        links: { area: [[40, 215], [318, 215], [300, 345], [40, 440]], words: [212, 294], cracks: [[318, 215], [300, 345], [170, 215]] },
        canonical: { area: [[318, 215], [440, 215], [446, 340], [372, 440], [300, 345]], words: [374, 312], cracks: [[318, 215], [446, 340], [372, 440], [300, 345], [440, 215]] },
        index: { area: [[440, 215], [730, 215], [730, 470], [446, 340]], words: [564, 292], cracks: [[440, 215], [446, 340], [612, 215]] },
        speed: { area: [[40, 440], [300, 345], [372, 440], [370, 620], [40, 620]], words: [256, 470], cracks: [[300, 345], [372, 440], [172, 392]] },
        access: { area: [[372, 440], [446, 340], [730, 470], [730, 620], [370, 620]], words: [498, 474], cracks: [[372, 440], [446, 340], [592, 407]] },
    };

    const path = (points) => points.map(([x, y], i) => `${i ? 'L' : 'M'}${x.toFixed(1)} ${y.toFixed(1)}`).join('');
    const level = (score) => (score >= 90 ? 'good' : score >= 70 ? 'fair' : score >= 40 ? 'weak' : 'bad');

    // a crack runs in from an edge, forks once, and stops before the words
    const crack = ([x, y], [cx, cy], random) => {
        const main = [[x, y]];
        for (let i = 1; i <= 6; i++) {
            const part = (0.56 * i) / 6;
            main.push([x + (cx - x) * part + (random() - 0.5) * 16, y + (cy - y) * part + (random() - 0.5) * 16]);
        }
        const [fx, fy] = main[3];
        const side = random() > 0.5 ? 1 : -1;
        const fork = [[fx, fy], [fx + (main[4][0] - fx) * 0.7 - side * 9, fy + (main[4][1] - fy) * 0.7 + side * 8], [fx + (main[6][0] - fx) * 0.6 - side * 20, fy + (main[6][1] - fy) * 0.6 + side * 12]];
        return path(main) + path(fork);
    };

    const picture = (more = '') => `<image href="${PICTURE}" width="760" height="620" ${more}/>`;
    const frame = (inside, more) => `<svg viewBox="0 0 760 620" ${more}>${inside}</svg>`;

    /** Just the ice. fill() can then show it from the bottom up. */
    function plain(box) {
        box.innerHTML = frame(`<clipPath id="risen"><rect id="rise" x="0" y="0" width="760" height="620"/></clipPath>${picture('class="ghost"')}${picture('clip-path="url(#risen)"')}`, 'aria-hidden="true"');
    }
    function fill(part) {
        const top = 600 - part * 580;
        document.getElementById('rise')?.setAttribute('y', top.toFixed(1));
    }

    function draw(box, groups) {
        let state = 41;
        const random = () => (state = (state * 16807) % 2147483647) / 2147483647;
        const parts = groups.map((group) => ({ ...PARTS[group.id], ...group, level: level(group.score) }));
        const tints = parts.map((part) => `<path class="tint is-${part.level}" d="${path(part.area)}Z"/>${part.level === 'bad' ? `<path class="shade" d="${path(part.area)}Z"/>` : ''}`).join('');
        const lines = parts.map((part) => `<path class="edge" d="${path(part.area)}Z"/>`).join('');
        const cracks = parts.map((part) => part.cracks.slice(0, Math.ceil(part.issues / 1.5)).map((from) => {
            const line = crack(from, part.words, random);
            return `<path class="crack-light" d="${line}"/><path class="crack" d="${line}"/>`;
        }).join('')).join('');
        const buttons = parts.map((part) => `<g class="piece" data-group="${part.id}" role="button" tabindex="0" aria-label="${part.name}, ${part.score} out of 100, ${part.issues} to fix"><path class="piece-face" d="${path(part.area)}Z"/><text class="piece-name" x="${part.words[0]}" y="${part.words[1] - 9}">${part.name}</text><text class="piece-score" x="${part.words[0]}" y="${part.words[1] + 22}">${part.score}</text></g>`).join('');
        box.innerHTML = frame(`<mask id="ice" style="mask-type:alpha">${picture()}</mask><g mask="url(#ice)">${picture()}${tints}${lines}${cracks}</g><g mask="url(#ice)">${buttons}</g>`, 'role="group" aria-label="Scores"');
    }
    return { draw, plain, fill, level };
})();
