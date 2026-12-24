<?php
/**
 * seeds/mn-inspection-cleanup.json run through api/lib-mn-inspection-cleanup.php
 * on SQLite, with the planned rows built from the plan (their error pages as
 * DHS and Chrome served them) beside a real report. Checks: the dry run deletes
 * nothing; apply deletes exactly the four rows and their findings; a row that
 * now holds a document, or moved, is skipped; a second run does nothing.
 *
 *   php -d extension=pdo_sqlite scripts/test-mn-inspection-cleanup.php
 */

require_once dirname(__DIR__) . '/api/lib-mn-inspection-cleanup.php';

$plan = json_decode(file_get_contents(dirname(__DIR__) . '/seeds/mn-inspection-cleanup.json'), true);
$fail = 0;
function check($ok, $what) { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) $fail++; }

function fixture(array $plan, array $texts) {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE inspection_facilities (id INTEGER PRIMARY KEY, state TEXT, facility_name TEXT, program_name TEXT)');
    $pdo->exec('CREATE TABLE inspection_reports (id INTEGER PRIMARY KEY, facility_id INTEGER, report_id TEXT, raw_content TEXT)');
    $pdo->exec('CREATE TABLE inspection_highlights (id INTEGER PRIMARY KEY, report_id INTEGER, facility_id INTEGER, finding_key TEXT, status TEXT)');
    $pdo->exec('CREATE TABLE inspection_report_counts (report_id INTEGER, facility_id INTEGER, n INTEGER)');
    $pdo->exec("INSERT INTO inspection_facilities VALUES (1002, 'MN', 'Nexus Gerard Family Healing', '831080'), (948, 'MN', '180 Degrees Inc Hope House', '1086169')");
    $ins = $pdo->prepare('INSERT INTO inspection_reports VALUES (?, ?, ?, ?)');
    foreach ($plan['drop'] as $i => $d) $ins->execute(array($d['id'], $d['facility_id'], $d['report_id'], $texts[$i]));
    $ins->execute(array(5, 948, 'MN-1086169-001', "December 2, 2024\n\nCORRECTION ORDER\n\nDear Daniel Pfarr: " . str_repeat('finding text ', 40)));
    $pdo->exec('INSERT INTO inspection_highlights (report_id, facility_id, finding_key, status) VALUES (5, 948, "k", "approved"), (120264, 948, "j", "pending")');
    return $pdo;
}
$block = array(
    "Verifying your browser before proceeding...\n\nIncident ID: e0a47b4c-ccfn-4f33-bd98-d3b9d2376baa",
    "This page isn\u{2019}t working\n\nwww.dhs.state.mn.us is currently unable to handle this request.\n\nHTTP ERROR 503\nReload",
    "Access to www.dhs.state.mn.us was denied\n\nYou don't have authorization to view this page.\n\nHTTP ERROR 403\nReload",
    "Access to www.dhs.state.mn.us was denied\n\nYou don't have authorization to view this page.\n\nHTTP ERROR 403\nReload",
);
$one = function (PDO $pdo, $sql) { return (int) $pdo->query($sql)->fetchColumn(); };

check(($plan['state'] ?? '') === 'MN' && count($plan['drop']) === 4, 'the plan names four Minnesota rows');
$pdo = fixture($plan, $block);
$dry = kop_mnclean_run($pdo, $plan, false);
check(count($dry['dropped']) === 4, 'dry run: all four would go');
check($one($pdo, 'SELECT COUNT(*) FROM inspection_reports') === 5, 'dry run deletes nothing');
$run = kop_mnclean_run($pdo, $plan, true);
check($run['dropped'] === $dry['dropped'], 'apply does what the dry run said');
check($one($pdo, 'SELECT COUNT(*) FROM inspection_reports') === 1 && $one($pdo, 'SELECT COUNT(*) FROM inspection_reports WHERE id = 5') === 1, 'only the real report is left');
check($one($pdo, 'SELECT COUNT(*) FROM inspection_highlights WHERE report_id <> 5') === 0 && $one($pdo, 'SELECT COUNT(*) FROM inspection_highlights') === 1, 'the deleted rows\' findings go, the real one stays');
$again = kop_mnclean_run($pdo, $plan, true);
check(!$again['dropped'], 'a second run: nothing left to do');

// A row that got its document since the plan stays.
$texts = $block;
$texts[0] = "October 1, 2026\n\nLICENSING REVIEW\n\n" . str_repeat('real report text ', 40);
$pdo = fixture($plan, $texts);
$r = kop_mnclean_run($pdo, $plan, true);
check(count($r['dropped']) === 3 && $one($pdo, 'SELECT COUNT(*) FROM inspection_reports WHERE id = 79785') === 1, 'a row that now holds a document is kept');
check(kop_mnclean_is_block_page("www.dhs.state.mn.us is currently unable to handle this request") && !kop_mnclean_is_block_page('CORRECTION ORDER'), 'block-page markers');

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
