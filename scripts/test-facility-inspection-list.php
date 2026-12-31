<?php
/**
 * Offline checks of the inspection list on facility pages: Utah's checklist
 * PDF links (kop_ih_ut_checklist_links() in inc/inspection-highlights.php),
 * Utah's findings whole with what the state decided
 * (kop_facility_pages_ut_findings()), every report listed with the older ones
 * of a very long list folded (templates/facility-page.php), and the purge that
 * brings the change to cached pages. Runs on a small made-up database, no mirror needed.
 *
 *   php -d extension=pdo_sqlite -d extension=mbstring scripts/test-facility-inspection-list.php [--out=page.html]
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$args = getopt('', array('out::'));
$scratch = sys_get_temp_dir() . '/kop-ut-checklists-' . getmypid();
mkdir($scratch . '/uploads/inspection-reports/ut', 0777, true);
$db_path = $scratch . '/test.sqlite';
register_shutdown_function(function () use ($scratch, $db_path) {
    foreach (array($scratch . '/uploads/inspection-reports/ut/index.json', $db_path) as $f) @unlink($f);
    foreach (array('/uploads/inspection-reports/ut', '/uploads/inspection-reports', '/uploads', '') as $d) @rmdir($scratch . $d);
});
file_put_contents($scratch . '/uploads/inspection-reports/ut/index.json', json_encode(array(
    'generated' => '2026-12-25T00:00:00+00:00',
    'files' => array('checklist_976831' => 'https://drive.google.com/file/d/DRIVE-A/view', 'checklist_838102' => 'https://drive.google.com/file/d/DRIVE-B/view'),
)));
function wp_upload_dir($time = null, $create = true) {
    return array('basedir' => $GLOBALS['scratch'] . '/uploads', 'baseurl' => 'https://example.test/wp-content/uploads');
}

$db = new PDO('sqlite:' . $db_path);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE facilities_v2 (id INTEGER PRIMARY KEY, unique_name TEXT, json_data TEXT, created_at TEXT, updated_at TEXT, schema_version INTEGER, name TEXT,
    name_key TEXT, state TEXT, city TEXT, country TEXT, status TEXT, facility_type TEXT, start_year INTEGER, end_year INTEGER)");
$db->exec('CREATE TABLE wpdl_posts (ID INTEGER PRIMARY KEY, post_name TEXT, post_title TEXT, post_excerpt TEXT, post_content TEXT, post_status TEXT, post_type TEXT, post_date TEXT, post_modified_gmt TEXT)');
$db->exec('CREATE TABLE wpdl_postmeta (meta_id INTEGER PRIMARY KEY, post_id INTEGER, meta_key TEXT, meta_value TEXT)');
$db->exec('CREATE TABLE wpdl_kop_operators (id INTEGER PRIMARY KEY, name TEXT, json_data TEXT, created_at TEXT, updated_at TEXT)');
$db->exec('CREATE TABLE wpdl_kop_operator_facilities (id INTEGER PRIMARY KEY, operator_id INTEGER, facility_id INTEGER, relationship TEXT, sort_order INTEGER)');
$db->exec("CREATE TABLE inspection_facilities (id INTEGER PRIMARY KEY, state TEXT, facility_name TEXT, full_address TEXT, phone TEXT, program_category TEXT, program_name TEXT,
    executive_director TEXT, bed_capacity TEXT, license_exp_date TEXT, relicense_visit_date TEXT, action TEXT)");
$db->exec("CREATE TABLE inspection_reports (id INTEGER PRIMARY KEY, facility_id INTEGER, report_id TEXT, report_date TEXT, report_url TEXT, raw_content TEXT,
    content_length INTEGER, summary TEXT, categories_json TEXT)");
$fac = $db->prepare('INSERT INTO inspection_facilities (id, state, facility_name) VALUES (?, ?, ?)');
$fac->execute(array(1, 'UT', 'Example Ridge Academy'));
$db->exec("UPDATE inspection_facilities SET program_name = '90001' WHERE id = 1");   // the state's facility ID
$fac->execute(array(2, 'OH', 'Example Ridge Academy'));
for ($i = 3; $i <= 120; $i++) $fac->execute(array($i, 'UT', 'Example Program ' . $i));   // each record needs one to have a page
$rep = $db->prepare('INSERT INTO inspection_reports (id, facility_id, report_id, report_date, report_url, raw_content, summary, categories_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$rows = array(
    // No checklist: an investigation.
    array(11, 1, '2026-03-03', '03/03/2026', '', '', 'Investigation Inspection', '{"Inspection Type":"Investigation Inspection","Findings Count":"0"}'),
    // One, archived in Drive.
    array(12, 1, '2026-01-15', '01/15/2026', '', 'Checklist 838102: Census: 13; Capacity: 16; Contact: A; Licensor: B', 'Unannounced, Annual Inspection', '{}'),
    // One, after a finding, not archived: the state's download.
    array(13, 1, '2025-06-05', '06/05/2025', '', "R501-1-8(3): Storage \u{2014} Chemicals were not secured.\nChecklist 655391: Census: 12; Capacity: 16", '2nd Unannounced (1 finding)', '{}'),
    // Two, one of them listed twice, one archived.
    array(14, 1, '2026-04-16', '04/16/2026', '', "Checklist 976831: Census: 13\r\nChecklist 976851: Census: 13\r\nChecklist 976831: Census: 13", '2nd Unannounced', '{}'),
    // A row that does have an address keeps it.
    array(15, 1, '2024-01-01', '01/01/2024', 'https://example.org/report', 'Checklist 1: Census: 1', 'Kept', '{}'),
    // The word in a sentence is not a checklist line; nor does another state's row get Utah's links.
    array(16, 1, '2023-01-01', '01/01/2023', '', 'The licensor reviewed Checklist 838102: complete.', 'Mentioned', '{}'),
    array(21, 2, '2026-01-01', '01/01/2026', '', 'Checklist 838102: Census: 13', 'Ohio', '{}'),
);
foreach ($rows as $r) $rep->execute($r);
// An investigation: a rule, a repeated-rule finding with lines under it, and a finding under the Utah Code.
$long = 'The provider was out of compliance ' . str_repeat('by leaving a client unsupervised ', 90) . 'LAST WORDS.';
$rep->execute(array(17, 1, '2026-06-19', '06/19/2026', '',
    "R380-80-5(10): Services and supervision to meet each clients needs \u{2014} $long <br/>\n"
    . "26B-2-123(1)(a)-(b): Use of a cruel, severe, unusual, or unnecessary practice on a child \u{2014} Staff induced physical pain. <br/><br/>\n"
    . "R380-80-6(1)(a)-(i): Client rights \u{2014} Two things were found:\n1. A slur.\n2. A threat.",
    'Complaint, Investigation Inspection (3 findings)', json_encode(array('Inspection Type' => 'Complaint, Investigation Inspection', 'Findings Count' => '3', 'Findings' => array(
        array('rule' => 'R380-80-5(10)', 'category' => 'CITED', 'level' => 'Extreme', 'cmp_amount' => 4000, 'warn_cmp_amount' => 500, 'correction_action' => 'Staff ratio met.', 'correction_date' => '2026-07-27', 'correction_verification' => 'Correction Verified', 'under_appeal' => true),
        array('rule' => '26B-2-123(1)(a)-(b)', 'category' => 'REPEAT_CITED', 'level' => 'High', 'cmp_amount' => 0, 'warn_cmp_amount' => 200, 'correction_action' => '', 'correction_date' => '', 'correction_verification' => 'Follow-up required to verify compliance/maintenance', 'under_appeal' => false),
        array('rule' => 'R380-80-6(1)(a)-(i)', 'category' => 'CITED', 'level' => 'Low', 'cmp_amount' => null, 'warn_cmp_amount' => 100, 'correction_action' => 'Retrained.', 'correction_date' => '', 'correction_verification' => '', 'under_appeal' => false),
    )))));
// A long list in another state: 130 reports, each with a finding the scanner reads.
$fac->execute(array(900, 'TX', 'Example Long Hospital'));
for ($i = 1; $i <= 130; $i++) {
    $rep->execute(array(1000 + $i, 900, 'TX' . $i, date('m/d/Y', strtotime('2026-06-01 -' . $i . ' days')), '', 'Checklist 838102: Census: 1', 'Visit ' . $i, '{}'));
}
$v2 = $db->prepare('INSERT INTO facilities_v2 (id, unique_name, name, state, country, json_data, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
for ($i = 1; $i <= 120; $i++) {
    $name = $i === 1 ? 'Example Ridge Academy' : 'Example Program ' . $i;
    $v2->execute(array($i, $name, $name, $i === 120 ? 'OH' : 'UT', 'United States', json_encode(array('schemaVersion' => 2, 'identification' => array('name' => $name), 'location' => array('state' => 'UT', 'country' => 'United States'))), '2026-12-01 00:00:00'));
}
$v2->execute(array(900, 'Example Long Hospital', 'Example Long Hospital', 'TX', 'United States', json_encode(array('schemaVersion' => 2, 'identification' => array('name' => 'Example Long Hospital'), 'location' => array('state' => 'TX', 'country' => 'United States'))), '2026-12-01 00:00:00'));
$db = null;

require __DIR__ . '/kop-test-harness.php';
require_once dirname(__DIR__) . '/inc/citations.php';
require_once dirname(__DIR__) . '/inc/ut-investigation-pdfs.php';

$failures = 0;
$check = function ($label, $ok, $detail = '') use (&$failures) {
    if (!$ok) $failures++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n";
};
$state_copy = function ($id) { return 'https://cclapi.dlbc.utah.gov/api/public/checklist/' . $id . '?dl=1'; };

// ---- The data ---------------------------------------------------------------
$key = array(kop_facility_pages_name_key('Example Ridge Academy'));
$ut = kop_facility_pages_inspections($key, 'UT', 'Utah');
$by = array_column($ut['reports'], null, 'id');
$check('an investigation without a checklist: KOP\'s own PDF', $by[11]['links'] === array(array('label' => 'KOP-made copy (PDF)', 'url' => 'https://example.test/utah-investigation/90001-2026-03-03/')));
$check('one checklist: the Drive copy', $by[12]['links'] === array(array('label' => 'Checklist (PDF)', 'url' => 'https://drive.google.com/file/d/DRIVE-B/view')) && $by[12]['url'] === $by[12]['links'][0]['url']);
$check('one checklist not archived: the state\'s download', array_column($by[13]['links'], 'url') === array($state_copy(655391)));
$check('two checklists: both, numbered, each once', $by[14]['links'] === array(
    array('label' => 'Checklist 1 (PDF)', 'url' => 'https://drive.google.com/file/d/DRIVE-A/view'),
    array('label' => 'Checklist 2 (PDF)', 'url' => $state_copy(976851)),
), json_encode(array_column($by[14]['links'], 'url'), JSON_UNESCAPED_SLASHES));
$check('a report with its own address keeps it', $by[15]['url'] === 'https://example.org/report' && !isset($by[15]['links']));
$check('a checklist named mid-sentence is not a link: the row has no checklist, so KOP\'s own PDF', array_column($by[16]['links'], 'label') === array('KOP-made copy (PDF)'));
$oh = kop_facility_pages_inspections($key, 'OH', 'Ohio');
$check('another state\'s report gets no Utah link', $oh['reports'][0]['url'] === '' && !isset($oh['reports'][0]['links']));

// ---- Utah's findings, whole ---------------------------------------------------
$f = $by[17]['findings'];
$check('three findings, the Utah Code one on its own', array_column($f, 'standard') === array(
    'R380-80-5(10) Services and supervision to meet each clients needs',
    '26B-2-123(1)(a)-(b) Use of a cruel, severe, unusual, or unnecessary practice on a child',
    'R380-80-6(1)(a)-(i) Client rights'), json_encode(array_column($f, 'standard'), JSON_UNESCAPED_SLASHES));
$check('nothing cut, no markup', $f[0]['text'] === trim($long) && $f[1]['text'] === 'Staff induced physical pain.' && $f[2]['text'] === "Two things were found:\n1. A slur.\n2. A threat.");
$check('severity, fine, repeat, appeal', $f[0]['facts'] === array('Severity: Extreme', 'Fine: $4,000', 'Under appeal') && $f[1]['facts'] === array('Severity: High', 'Repeat citation') && $f[2]['facts'] === array('Severity: Low'));
$check('correction', $f[0]['correction'] === 'Staff ratio met. (Correction Verified, Jul 27, 2026)' && $f[1]['correction'] === 'Follow-up required to verify compliance/maintenance' && $f[2]['correction'] === 'Retrained.');
$other = kop_facility_pages_ut_findings("R1-2-3(4): Title \u{2014} Text", array('Findings' => array(array('rule' => 'R9-9-9', 'level' => 'High'))));
$check('verdicts of other rules are not attached', count($other) === 1 && !isset($other[0]['facts']));
$check('no findings is said only where the state counted none', !empty($by[11]['clean']) && empty($by[17]['clean']) && empty($by[12]['clean']));

// ---- The page ---------------------------------------------------------------
$page = kop_facility_page_data(1);
$check('the page has the inspections', is_array($page['inspections'] ?? null) && (int) $page['inspections']['total'] === 7);
$GLOBALS['kop_test_query_vars'] = array('kop_facility' => $page['slug'] ?? '');
$GLOBALS['kop_facility_page'] = $page;
ob_start();
include dirname(__DIR__) . '/templates/facility-page.php';
$html = ob_get_clean();
if (!empty($args['out'])) file_put_contents($args['out'], $html);
$list = preg_match('#<ol class="kop-fp-reports">.*?</ol>#s', $html, $m) ? $m[0] : '';
$check('the page prints four checklist links', substr_count($list, '>Checklist') === 4 && substr_count($list, '>KOP-made copy (PDF)') === 3);   // two investigations, one row with no checklist
$check('...and "Open report" for the row with its own address', substr_count($list, '>Open report<') === 1);
$check('...to the Drive copy and to the state', strpos($list, 'href="https://drive.google.com/file/d/DRIVE-A/view"') !== false && strpos($list, 'href="' . $state_copy(976851) . '"') !== false);

$check('the investigation prints whole', strpos($list, 'LAST WORDS.') !== false && strpos($list, 'Complaint, Investigation Inspection (3 findings)') !== false && strpos($list, 'Severity: Extreme') !== false && strpos($list, 'Fine: $4,000') !== false);
$check('one without findings says so', strpos($list, 'No findings recorded') !== false);

$page = kop_facility_page_data(900);
$check('every report of a long list is there', count($page['inspections']['reports']) === 130);
$GLOBALS['kop_facility_page'] = $page;
ob_start();
include dirname(__DIR__) . '/templates/facility-page.php';
$html = ob_get_clean();
$check('...the newest 100 in the list, 30 in a fold', strpos($html, 'The newest 100 reports') !== false && strpos($html, 'The 30 older reports') !== false
    && substr_count($html, '<span class="kop-fp-report-date">') === 130);
$check('...and no Utah link on Texas rows', strpos($html, 'Checklist (PDF)') === false);

// ---- The one-time purge -------------------------------------------------------
$GLOBALS['kop_test_wpdb_writes'] = true;
$purged = array();
for ($i = 0; $i < 6; $i++) $purged[] = count(kop_facility_pages_purge_deployed(2));
$check('the purge covers every page in batches, once', get_option('kop_fp_deploy_purge') === '2:done' && max($purged) <= 50 && array_sum($purged) >= 100 && array_sum(array_slice($purged, 3)) === 0, implode(', ', $purged));
$check('a later round runs again', count(kop_facility_pages_purge_deployed(3)) > 0);

echo $failures ? "\n$failures failed\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
