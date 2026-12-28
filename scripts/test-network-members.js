#!/usr/bin/env node
/**
 * Network map: the NATSAP members button (js/network-map/members.js).
 *
 *   node scripts/test-network-members.js
 *
 * The store's membership fields, the counts, the fade and how it shares the
 * renderer with the timeline's, the link's natsap=1, the page's button and
 * script, and the words in the list and card. A few seconds.
 */
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const { buildSandbox } = require('./test-network-modules.js');

const ROOT = path.join(__dirname, '..');
const DATA_DIR = path.join(ROOT, 'js', 'data', 'network');
const failures = [];
let passed = 0;
function check(condition, message) { if (condition) passed++; else failures.push(message); }

const graph = JSON.parse(fs.readFileSync(path.join(DATA_DIR, 'graph.json'), 'utf8'));
const layout = JSON.parse(fs.readFileSync(path.join(DATA_DIR, 'layout.json'), 'utf8'));
const { sandbox } = buildSandbox();
['members.js', 'card.js', 'url-state.js'].forEach((file) => {
    vm.runInContext(fs.readFileSync(path.join(ROOT, 'js', 'network-map', file), 'utf8'), sandbox, { filename: file });
});

/* Fixed statuses, so the test does not wait on the next build of graph.json. */
const members = graph.nodes.filter((n) => n.natsap && n.kind === 'facility').slice(0, 3);
members[0].natsapStatus = 'current';
members[1].natsapStatus = 'former';
delete members[2].natsapStatus;
const outsider = graph.nodes.find((n) => !n.natsap);
outsider.natsapStatus = 'former';
const store = sandbox.KOPNetworkStore.create();
store.hydrate(graph, layout);
const [current, former, undated] = members.map((n) => store.node(n.id));
const other = store.node(outsider.id);
check(current.natsapStatus === 'current' && former.natsapStatus === 'former' && undated.natsapStatus === '',
    'the store does not carry the membership status');
check(other.natsapStatus === '', 'a name that is no member carries a membership status');

const M = sandbox.KOPNetworkMembers;
const counts = M.countsOf([current, former, undated, other, store.node('natsap')]);
check(counts.total === 3 && counts.current === 1 && counts.former === 1 && counts.undated === 1,
    'counts are ' + JSON.stringify(counts) + ' (NATSAP itself is not its own member)');
check(M.sentence(counts) === '3 NATSAP members on the board: 1 current, 1 former, 1 with no dates on record.', M.sentence(counts));

/* The fade: members keep their strength, the timeline's set is untouched. */
const faded = {};
const classes = {};
const attrs = {};
let onClick = null;
let scene = { nodes: [current, former, other] };
let said = '';
const api = M.create({
    store,
    renderer: { setFaded: (ids, source) => { faded[source || 'timeline'] = ids; } },
    focus: { scene: () => scene },
    announce: (text) => { said = text; },
    button: {
        addEventListener: (type, fn) => { onClick = fn; },
        setAttribute: (k, v) => { attrs[k] = v; },
        classList: { toggle: (k, v) => { classes[k] = v; } }
    }
});
onClick();
check(api.isOn() && attrs['aria-pressed'] === 'true' && classes['is-on'], 'the button does not show it is on');
check(faded.natsap[other.id] && !faded.natsap[current.id] && !faded.natsap[former.id], 'the wrong names fade');
check(!('timeline' in faded), 'the members button wrote the timeline\'s fade');
check(/^2 NATSAP members on the board: 1 current, 1 former\.$/.test(said), 'said "' + said + '"');
scene = { nodes: [other] };
api.sync();
check(faded.natsap === null, 'a board with no member on it is faded whole');
onClick();
check(!api.isOn() && faded.natsap === null, 'off leaves a fade behind');

/* The two inks differ, and both read on every status fill (4.5:1). */
const C = sandbox.KOPNetworkCanvas;
const lum = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255)
    .map((v) => (v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4)))
    .reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
const contrast = (a, b) => { const x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
[C.NATSAP_INK, C.NATSAP_FORMER_INK].forEach((ink) => Object.keys(C.STATUS_FILLS).forEach((status) => {
    const ratio = contrast(ink, C.STATUS_FILLS[status]);
    check(ratio >= 4.5, ink + ' on ' + status + ' is ' + ratio.toFixed(2) + ':1');
}));
check(C.NATSAP_INK !== C.NATSAP_FORMER_INK, 'current and former members are the same ink');

const Card = sandbox.KOPNetworkCard;
if (Card && Card.summary) {
    check(Card.summary(former, { store }).lines.indexOf('Former NATSAP member') !== -1, 'the card does not call a former member former');
    check(Card.summary(current, { store }).lines.indexOf('NATSAP member') !== -1, 'the card does not name a member');
}

const U = sandbox.KOPNetworkUrlState;
check(U.format(['a'], 'focus', null, false, null, false, null, true) === '#open=a&natsap=1' &&
    U.parse('#open=a&natsap=1').natsap === true && U.parse('#open=a').natsap === false, 'natsap=1 does not round-trip in the link');

const page = fs.readFileSync(path.join(ROOT, 'templates', 'page-network-map.php'), 'utf8');
const enqueue = fs.readFileSync(path.join(ROOT, 'inc', 'enqueue.php'), 'utf8');
check(page.indexOf('id="kop-network-natsap"') !== -1, 'the page has no NATSAP members button');
check(/'timeline', 'members',/.test(enqueue), 'members.js is not loaded on the page');

failures.forEach((f) => console.error('  FAIL ' + f));
console.log(failures.length ? 'network members tests: FAIL (' + failures.length + ')' : 'network members tests: PASS (' + passed + ' checks)');
process.exit(failures.length ? 1 : 0);
