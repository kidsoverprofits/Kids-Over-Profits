<?php
/**
 * Offline checks of the checklist PDF links on Utah facility pages
 * (kop_ih_ut_checklist_links() in inc/inspection-highlights.php, the 'links'
 * kop_facility_pages_report_findings() adds, the list in
 * templates/facility-page.php) and of the one-time cache purge that brings
 * them to cached pages. Runs on a small made-up database, no mirror needed.
 *
 *   php -d extension=pdo_sqlite -d extension=mbstring scripts/test-ut-checklist-links.php [--out=page.html]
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
$fac->execute(array(2, 'OH', 'Example Ridge Academy'));
for ($i = 3; $i <= 120; $i++) $fac->execute(array($i, 'UT', 'Example Program ' . $i));   // each record needs one to have a page
$rep = $db->prepare('INSERT INTO inspection_reports (id, facility_id, report_id, report_date, report_url, raw_content, summary, categories_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$rows = array(
    // No checklist: an investigation.
    array(11, 1, '2026-03-03', '03/03/2026', '', '', 'Investigation Inspection', '{}'),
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
$v2 = $db->prepare('INSERT INTO facilities_v2 (id, unique_name, name, state, country, json_data, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
for ($i = 1; $i <= 120; $i++) {
    $name = $i === 1 ? 'Example Ridge Academy' : 'Example Program ' . $i;
    $v2->execute(array($i, $name, $name, $i === 120 ? 'OH' : 'UT', 'United States', json_encode(array('schemaVersion' => 2, 'identification' => array('name' => $name), 'location' => array('state' => 'UT', 'country' => 'United States'))), '2026-12-01 00:00:00'));
}
$db = null;

require __DIR__ . '/kop-test-harness.php';
require_once dirname(__DIR__) . '/inc/citations.php';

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
$check('no checklist: no link', $by[11]['url'] === '' && !isset($by[11]['links']));
$check('one checklist: the Drive copy', $by[12]['links'] === array(array('label' => 'Checklist (PDF)', 'url' => 'https://drive.google.com/file/d/DRIVE-B/view')) && $by[12]['url'] === $by[12]['links'][0]['url']);
$check('one checklist not archived: the state\'s download', array_column($by[13]['links'], 'url') === array($state_copy(655391)));
$check('two checklists: both, numbered, each once', $by[14]['links'] === array(
    array('label' => 'Checklist 1 (PDF)', 'url' => 'https://drive.google.com/file/d/DRIVE-A/view'),
    array('label' => 'Checklist 2 (PDF)', 'url' => $state_copy(976851)),
), json_encode(array_column($by[14]['links'], 'url'), JSON_UNESCAPED_SLASHES));
$check('a report with its own address keeps it', $by[15]['url'] === 'https://example.org/report' && !isset($by[15]['links']));
$check('a checklist named mid-sentence is not a link', $by[16]['url'] === '');
$oh = kop_facility_pages_inspections($key, 'OH', 'Ohio');
$check('another state\'s report gets no Utah link', $oh['reports'][0]['url'] === '' && !isset($oh['reports'][0]['links']));

// ---- The page ---------------------------------------------------------------
$page = kop_facility_page_data(1);
$check('the page has the inspections', is_array($page['inspections'] ?? null) && (int) $page['inspections']['total'] === 6);
$GLOBALS['kop_test_query_vars'] = array('kop_facility' => $page['slug'] ?? '');
$GLOBALS['kop_facility_page'] = $page;
ob_start();
include dirname(__DIR__) . '/templates/facility-page.php';
$html = ob_get_clean();
if (!empty($args['out'])) file_put_contents($args['out'], $html);
$list = preg_match('#<ol class="kop-fp-reports">.*?</ol>#s', $html, $m) ? $m[0] : '';
$check('the page prints four checklist links', substr_count($list, '>Checklist') === 4 && substr_count($list, 'class="kop-fp-report-links"') === 3);
$check('...and "Open report" for the row with its own address', substr_count($list, '>Open report<') === 1);
$check('...to the Drive copy and to the state', strpos($list, 'href="https://drive.google.com/file/d/DRIVE-A/view"') !== false && strpos($list, 'href="' . $state_copy(976851) . '"') !== false);

// ---- The one-time purge -------------------------------------------------------
$GLOBALS['kop_test_wpdb_writes'] = true;
$purged = array();
for ($i = 0; $i < 6; $i++) $purged[] = count(kop_facility_pages_purge_ut_checklists());
$check('the purge covers Utah\'s records in batches, once', get_option('kop_fp_ut_checklists_purged') === 'done' && max($purged) <= 50 && array_sum($purged) >= 100 && array_sum(array_slice($purged, 3)) === 0, implode(', ', $purged));

echo $failures ? "\n$failures failed\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
