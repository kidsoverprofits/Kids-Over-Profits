<?php
/**
 * Offline checks of KOP's PDFs of Utah investigations
 * (inc/ut-investigation-pdfs.php, inc/text-pdf.php) on a made-up database.
 *
 *   php -d extension=pdo_sqlite -d extension=mbstring scripts/test-ut-investigation-pdfs.php [--rows=rows.json --out=<dir>]
 *
 * --rows: a JSON list of rows as kop_utinv_select() returns them; a PDF of each
 * is written to --out for a look or for a text check.
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$args = getopt('', array('rows::', 'out::'));
$scratch = sys_get_temp_dir() . '/kop-utinv-' . getmypid();
mkdir($scratch . '/uploads', 0777, true);
$db_path = $scratch . '/test.sqlite';
function wp_upload_dir($time = null, $create = true) { return array('basedir' => $GLOBALS['scratch'] . '/uploads', 'baseurl' => 'https://example.test/wp-content/uploads'); }
function wp_mkdir_p($dir) { return is_dir($dir) || mkdir($dir, 0777, true); }
register_shutdown_function(function () use ($scratch) {
    $all = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($scratch, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($all as $f) { if ($f->isDir()) @rmdir($f->getPathname()); else @unlink($f->getPathname()); }
    @rmdir($scratch);
});

$db = new PDO('sqlite:' . $db_path);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE inspection_facilities (id INTEGER PRIMARY KEY, state TEXT, facility_name TEXT, full_address TEXT, program_category TEXT, program_name TEXT)');
$db->exec('CREATE TABLE inspection_reports (id INTEGER PRIMARY KEY, facility_id INTEGER, report_id TEXT, report_date TEXT, report_url TEXT, raw_content TEXT, summary TEXT, categories_json TEXT, created_at TEXT, updated_at TEXT)');
$fac = $db->prepare('INSERT INTO inspection_facilities VALUES (?, ?, ?, ?, ?, ?)');
$fac->execute(array(1, 'UT', 'Example Ridge Academy', '1 Main St, Provo, UT, 84601', 'Residential Treatment', '90001'));
$fac->execute(array(2, 'UT', 'Example Ridge Academy LLC', '', '', '90001'));   // the same program under its new name
$fac->execute(array(3, 'ID', 'Example Ridge Academy', '', '', '90001'));
$rep = $db->prepare("INSERT INTO inspection_reports VALUES (?, ?, ?, '', '', ?, ?, ?, '2026-07-01 00:00:00', '2026-11-03 00:00:00')");
$long = str_repeat('The provider (Utah) \\ left a client unsupervised. ', 60) . 'LASTWORDS';
$raw = "R380-80-5(10): Services \u{2014} $long <br/>\n26B-2-123(1)(a)-(b): Use of a cruel practice on a child \u{2014} Staff said \u{201C}no\u{201D} \u{2013} \u{0159}epeatedly.";
$cats = json_encode(array('Inspection Type' => 'Complaint, Investigation Inspection', 'Findings Count' => '2', 'Findings' => array(
    array('rule' => 'R380-80-5(10)', 'category' => 'CITED', 'level' => 'Extreme', 'cmp_amount' => 4000, 'warn_cmp_amount' => 500, 'correction_action' => 'Staff ratio met.', 'correction_date' => '2026-07-27', 'correction_verification' => 'Correction Verified', 'under_appeal' => true),
    array('rule' => '26B-2-123(1)(a)-(b)', 'category' => 'REPEAT_CITED', 'level' => 'High', 'cmp_amount' => 0, 'correction_action' => '', 'correction_date' => '', 'correction_verification' => 'Follow-up required', 'under_appeal' => false),
)));
$rep->execute(array(10, 1, '2026-06-19', $raw, 'Complaint, Investigation Inspection (2 findings)', $cats));
$rep->execute(array(11, 2, '2026-06-19', '', 'Complaint, Investigation Inspection', '{"Findings Count":"0"}'));
$rep->execute(array(12, 1, '2025-01-02', '', 'Investigation Inspection', '{"Inspection Type":"Investigation Inspection","Findings Count":"0"}'));
$rep->execute(array(13, 1, '2025-02-02', 'Checklist 555001: Census: 5; Capacity: 8', '2nd Unannounced', '{}'));
// A visit Utah attached no checklist to (Claude note #48): a PDF too, called an inspection.
$rep->execute(array(15, 1, '2026-12-01', "R380-600-7(16)(a)-(e): Critical incidents \u{2014} Reported late. <br/><br/>", 'Focus Inspection (1 finding)', '{"Inspection Type":"Focus Inspection","Findings Count":"1"}'));
$rep->execute(array(14, 3, '2025-03-03', '', 'Investigation Inspection', '{}'));
$db = null;

require __DIR__ . '/kop-test-harness.php';
require_once dirname(__DIR__) . '/inc/ut-investigation-pdfs.php';

$failures = 0;
$check = function ($label, $ok, $detail = '') use (&$failures) {
    if (!$ok) $failures++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n";
};
/** The words of a PDF this writer made: its text operators, page by page. */
$read = function ($pdf) {
    $pages = array();
    preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $m);
    foreach ($m[1] as $s) {
        preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\) Tj/s', gzuncompress($s), $t);
        $pages[] = mb_convert_encoding(implode(' ', array_map(function ($x) { return preg_replace('/\\\\(.)/s', '$1', $x); }, $t[1])), 'UTF-8', 'Windows-1252');
    }
    return $pages;
};

$check('address of an investigation', kop_utinv_url('90001', '2026-06-19', 'Complaint, Investigation Inspection') === 'https://example.test/utah-investigation/90001-2026-06-19/');
$check('a second investigation on one day', kop_utinv_url('90001', '2026-06-19-2', 'Investigation Inspection') === 'https://example.test/utah-investigation/90001-2026-06-19-2/' && kop_utinv_long_date('2026-06-19-2') === 'June 19, 2026');
$check('a visit with no checklist has one, a visit with a checklist none', kop_utinv_url('90001', '2026-12-01', 'Focus Inspection', '') === 'https://example.test/utah-investigation/90001-2026-12-01/'
    && kop_utinv_url('90001', '2025-02-02', '2nd Unannounced', "Checklist 555001: Census: 5") === '' && kop_utinv_url('90001', '2025-02-02', '2nd Unannounced', 'The licensor saw Checklist 5: fine.') !== '');
$check('no address for a routine visit, no ID or no date', kop_utinv_url('90001', '2026-06-19', '2nd Unannounced') === '' && kop_utinv_url('', '2026-06-19', 'Investigation') === '' && kop_utinv_url('90001', 'x', 'Investigation') === '');
$row = kop_utinv_row('90001', '2026-06-19');
$check('a program here under two names: the copy with the findings', (int) $row['id'] === 10);
$check('another state and a routine visit have none', kop_utinv_row('90001', '2025-03-03') === null && kop_utinv_row('90001', '2025-02-02') === null);

$bytes = kop_utinv_pdf($row);
$pages = $read($bytes);
$text = implode(' ', $pages);
$check('a PDF of several pages', strncmp($bytes, '%PDF-1.4', 8) === 0 && count($pages) >= 2, count($pages) . ' pages');
$check('every page says who made it and that the state did not', count(array_filter($pages, function ($p) { return strpos($p, 'Made by Kids Over Profits from Utah Office of Licensing data. Not a State of Utah document.') !== false; })) === count($pages));
$check('every page is numbered and names the source', count(array_filter($pages, function ($p) { return preg_match('/Page \d+ of \d+/', $p) && strpos($p, 'Source: Utah Office of Licensing') !== false; })) === count($pages));
$check('findings whole', substr_count($text, 'unsupervised.') === 60 && strpos($text, 'LASTWORDS') !== false && strpos($text, 'Finding 2 of 2') !== false);
$check('brackets, backslashes, quotes and accents survive', strpos($text, '(Utah) \\') !== false && strpos($text, "\u{201C}no\u{201D} \u{2013}") !== false);
$check('severity, fine, appeal, correction', strpos($text, 'Severity: Extreme | Fine: $4,000 | Under appeal') !== false && strpos($text, 'Correction: Staff ratio met. (Correction Verified, Jul 27, 2026)') !== false);
$check('the facts of the visit', strpos($text, 'June 19, 2026') !== false && strpos($text, '90001') !== false && strpos($text, 'Complaint, Investigation Inspection') !== false && strpos($text, 'Saved by KOP July 1, 2026') !== false);
$check('the same record gives the same file', kop_utinv_pdf($row) === $bytes);
$none = implode(' ', $read(kop_utinv_pdf(kop_utinv_row('90001', '2025-01-02'))));
$check('no findings is said', strpos($none, 'recorded no findings for this investigation') !== false);
$focus = implode(' ', $read(kop_utinv_pdf(kop_utinv_row('90001', '2026-12-01'))));
$check('a visit with no checklist: an inspection, the state attached no document, no markup', strpos($focus, 'Utah licensing inspection: Example Ridge Academy') !== false
    && strpos($focus, 'Utah attached no document to this inspection.') !== false && strpos($focus, 'Reported late.') !== false && strpos($focus, '<br') === false && strpos($focus, 'investigation') === false, $focus);

$first = kop_utinv_save_all();
$files = array_map('basename', glob(kop_utinv_dir() . '/*'));
$check('saved copies: one per investigation and visit with no checklist', $first['total'] === 3 && $first['written'] === 3 && $files === array('90001-2025-01-02.pdf', '90001-2026-06-19.pdf', '90001-2026-12-01.pdf'), implode(', ', $files));
$check('a second run writes nothing', kop_utinv_save_all()['written'] === 0);
$pdo->exec("UPDATE inspection_reports SET raw_content = 'R380-1-1: Rule \u{2014} Changed.' WHERE id = 12");
$again = kop_utinv_save_all();
$check('a changed record keeps the earlier copy beside the new', $again['changed'] === 1 && $again['written'] === 1 && is_file(kop_utinv_dir() . '/90001-2025-01-02.until-' . gmdate('Ymd') . '.pdf'));

if (!empty($args['rows']) && !empty($args['out'])) {
    if (!is_dir($args['out'])) mkdir($args['out'], 0777, true);
    $t = microtime(true);
    $n = 0;
    foreach (json_decode(file_get_contents($args['rows']), true) as $r) {
        file_put_contents($args['out'] . '/' . $r['program_name'] . '-' . $r['report_id'] . '-' . $r['id'] . '.pdf', kop_utinv_pdf($r));
        $n++;
    }
    printf("%d PDFs in %.1f s\n", $n, microtime(true) - $t);
}
echo $failures ? "\n$failures failed\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
