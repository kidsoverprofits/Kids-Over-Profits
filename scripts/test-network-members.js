#!/usr/bin/env node
/**
 * Network map: the NATSAP members button (js/network-map/members.js).
 *
 *   node scripts/test-network-members.js
 *
 * The store's membership fields, the counts, the lines on the board with the
 * switch on and off, the link's natsap=1, the page's button and script, and
 * the words in the card. A few seconds.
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
check(M.sentence(counts) === 'Membership lines on: 3 NATSAP members on the board, 1 current, 1 former, 1 with no dates on record.', M.sentence(counts));

/* The button: on and off through focus, said in the live region. */
const classes = {};
const attrs = {};
let onClick = null;
let lines = false;
let said = '';
const api = M.create({
    focus: { membersOn: () => lines, setMembers: (v) => { lines = v; }, scene: () => ({ nodes: [current, former, other] }) },
    announce: (text) => { said = text; },
    button: {
        addEventListener: (type, fn) => { onClick = fn; },
        setAttribute: (k, v) => { attrs[k] = v; },
        classList: { toggle: (k, v) => { classes[k] = v; } }
    }
});
onClick();
check(api.isOn() && attrs['aria-pressed'] === 'true' && classes['is-on'], 'the button does not show it is on');
check(said === 'Membership lines on: 2 NATSAP members on the board, 1 current, 1 former.', 'said "' + said + '"');
onClick();
check(!api.isOn() && attrs['aria-pressed'] === 'false' && said === 'Membership lines off.', 'the button does not turn off');

/* The board itself: no line to NATSAP when off, one to every member when on. */
const tradeLines = (scene) => scene.edges.filter((e) => store.isTradeLine(e));
const makeFocus = () => {
    const stub = new Proxy({}, { get: (t, k) => (k in t ? t[k] : (k === 'scene' ? { nodes: [], edges: [] } : () => 0)), set: (t, k, v) => { t[k] = v; return true; } });
    return sandbox.KOPNetworkFocus.create({ store, renderer: stub, viewport: stub, announce() {}, onChange() {} });
};
let focus = null;
try { focus = makeFocus(); } catch (e) { failures.push('focus did not start: ' + e.message); }
if (focus) {
    const off = focus.scene();
    check(tradeLines(off).length === 0, 'membership lines are drawn while off');
    check(!store.visible().edges.some((e) => store.isTradeLine(e)), 'the store lets a hand-drawn membership line through');
    check(!!store.visible().nodeIds['crater-lake-school'], 'a program only joined to NATSAP left the map');
    try { focus.setMembers(true); } catch (e) { /* drawing needs a real stage; the scene does not */ }
    check(focus.membersOn(), 'the lines did not turn on');
    const on = focus.scene();
    const shown = on.nodes.filter((n) => n.natsap && n.id !== 'natsap');
    check(shown.length > 0 && tradeLines(on).length === shown.length, tradeLines(on).length + ' lines for ' + shown.length + ' members on the board');
    check(!!on.nodeIds.natsap, 'NATSAP is not on the board with its lines');
    check(on.nodes.length === off.nodes.length + (off.nodeIds.natsap ? 0 : 1), 'turning the lines on brought more than NATSAP');
    check(JSON.stringify(on.hidden[shown[0].id]) === JSON.stringify(off.hidden[shown[0].id]), 'the lines changed a "+N"');
    try { focus.setMembers(false); } catch (e) { /* as above */ }
    check(tradeLines(focus.scene()).length === 0, 'the lines stayed after turning off');
}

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
check(page.indexOf('id="kop-network-natsap"') !== -1, 'the page has no membership lines button');
check(/'timeline', 'members',/.test(enqueue), 'members.js is not loaded on the page');

failures.forEach((f) => console.error('  FAIL ' + f));
console.log(failures.length ? 'network members tests: FAIL (' + failures.length + ')' : 'network members tests: PASS (' + passed + ' checks)');
process.exit(failures.length ? 1 : 0);
