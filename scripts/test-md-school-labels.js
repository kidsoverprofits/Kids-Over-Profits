/**
 * The two Maryland schools carry their label on /md-reports/ and no other provider does (js/inspections/states/md.js).
 *   node scripts/test-md-school-labels.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');

let adapter = null;
const safeString = (v) => (v === null || v === undefined ? '' : String(v).trim());
const sandbox = {
    console,
    window: { KOP: { reportPage: { safeString, ui: {}, formatDate: String, mount: (a) => { adapter = a; } } } },
    fetch: () => Promise.resolve({ ok: true, json: () => Promise.resolve({ facilities: [
        ['The Maryland School for the Blind', 'MD-maryland-school-for-the-blind-the'],
        ['The Maryland School for the Deaf', 'MD-maryland-school-for-the-deaf-the'],
        ['Linwood Center, Inc', 'MD-linwood-center-inc']
    ].map(([name, id]) => ({
        facility_info: { facility_name: name, program_name: id },
        reports: [{ report_id: '1', report_date: '2023-10-18', categories: { license_type: 'Residential School' } }]
    })) }) })
};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../js/inspections/states/md.js'), 'utf8'), sandbox);

const ctx = { reports: (f) => f.reports, plural: (n, w) => n + ' ' + w + (n === 1 ? '' : 's'), formatDate: String };
let failed = 0;
function check(ok, what) {
    console.log((ok ? 'PASS ' : 'FAIL ') + what);
    if (!ok) failed++;
}
adapter.load().then(({ facilities }) => {
    const first = facilities.map((f) => adapter.summary(f, ctx).stats[0].text);
    check(first[0] === 'Residential school for blind students', 'the School for the Blind is labelled first');
    check(first[1] === 'Residential school for deaf students', 'the School for the Deaf is labelled first');
    check(first[2] === '1 report', 'another residential school keeps its usual line');
    check(adapter.searchText(facilities[1]).includes('school for deaf students'), 'the label is searchable');
    check(!adapter.searchText(facilities[2]).includes('undefined'), 'no stray text in the search');
    console.log(failed ? failed + ' failed' : 'All passed');
    process.exit(failed ? 1 : 0);
});
