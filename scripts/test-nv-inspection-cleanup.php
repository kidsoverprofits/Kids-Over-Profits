<?php
/**
 * seeds/nv-inspection-cleanup.json run through api/lib-nv-inspection-cleanup.php
 * on SQLite. With tmp/prod.sqlite it copies the NV rows from the mirror;
 * without it, it builds them from the plan itself (each planned report on its
 * older row, a copy of it on the current row, plus a finding on each copy).
 * Checks: the dry run changes nothing; apply leaves one row per licence, every
 * report once, every NV row on its bare licence number, reviewed findings kept;
 * a second run finds nothing left to do.
 *
 *   php -d extension=pdo_sqlite scripts/test-nv-inspection-cleanup.php
 */

require_once dirname(__DIR__) . '/api/lib-nv-inspection-cleanup.php';

$root = dirname(__DIR__);
$plan = json_decode(file_get_contents("$root/seeds/nv-inspection-cleanup.json"), true);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE inspection_facilities (id INTEGER PRIMARY KEY, state TEXT, facility_name TEXT, program_name TEXT, program_category TEXT)');
$pdo->exec('CREATE TABLE inspection_reports (id INTEGER PRIMARY KEY, facility_id INTEGER NOT NULL, report_id TEXT NOT NULL, report_date TEXT, raw_content TEXT, categories_json TEXT)');
$pdo->exec('CREATE TABLE inspection_highlights (id INTEGER PRIMARY KEY, report_id INTEGER, facility_id INTEGER, finding_key TEXT, status TEXT, reviewed_by TEXT, reviewed_at TEXT, review_note TEXT)');
$pdo->exec('CREATE TABLE inspection_report_counts (report_id INTEGER, facility_id INTEGER, n INTEGER)');

$mirror = "$root/tmp/prod.sqlite";
if (file_exists($mirror)) {
    $pdo->exec("ATTACH '" . str_replace("'", "''", $mirror) . "' AS s");
    $pdo->exec("INSERT INTO inspection_facilities SELECT id, state, facility_name, program_name, program_category FROM s.inspection_facilities WHERE state = 'NV'");
    $nv = "SELECT r.id FROM s.inspection_reports r JOIN s.inspection_facilities f ON f.id = r.facility_id WHERE f.state = 'NV'";
    $pdo->exec("INSERT INTO inspection_reports SELECT id, facility_id, report_id, report_date, raw_content, categories_json FROM s.inspection_reports WHERE id IN ($nv)");
    $pdo->exec("INSERT INTO inspection_highlights SELECT id, report_id, facility_id, finding_key, status, reviewed_by, reviewed_at, review_note FROM s.inspection_highlights WHERE report_id IN ($nv)");
    $pdo->exec('DETACH s');
    echo "     rows from tmp/prod.sqlite\n";
} else {
    $fi = $pdo->prepare("INSERT OR IGNORE INTO inspection_facilities (id, state, facility_name, program_name) VALUES (?, 'NV', ?, ?)");
    foreach ($plan['remove'] as $r) $fi->execute(array($r['id'], $r['facility_name'], $r['program_name']));
    foreach ($plan['renames'] as $r) $fi->execute(array($r['id'], $r['from']['facility_name'], $r['from']['program_name']));
    $ri = $pdo->prepare('INSERT INTO inspection_reports (id, facility_id, report_id, categories_json) VALUES (?, ?, ?, ?)');
    $hi = $pdo->prepare('INSERT INTO inspection_highlights (report_id, facility_id, finding_key, status) VALUES (?, ?, ?, ?)');
    $twin = 900000;
    foreach ($plan['moves'] as $i => $m) {
        $ri->execute(array($m['id'], $m['from']['id'], $m['report_id'], '{}'));
        // The current row's copy carries the PDF name; one report in five exists only on the older row.
        if ($i % 5 !== 4) {
            $ri->execute(array(++$twin, $m['to']['id'], $m['report_id'], '{"archive_name":"NV_x_' . $m['report_id'] . '.pdf"}'));
            $hi->execute(array($twin, $m['to']['id'], 'k' . $m['report_id'], 'pending'));
        }
        // The older copy's finding was reviewed.
        $hi->execute(array($m['id'], $m['from']['id'], 'k' . $m['report_id'], 'approved'));
    }
    echo "     rows built from the plan (no tmp/prod.sqlite)\n";
}

$fail = 0;
function check($ok, $what) { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) $fail++; }
function one(PDO $pdo, $sql) { return $pdo->query($sql)->fetchColumn(); }

check(($plan['state'] ?? '') === 'NV', 'the plan is a Nevada plan');
$in = implode(',', array_map(function ($m) { return (int) $m['id']; }, $plan['moves']));
$old = implode(',', array_map(function ($r) { return (int) $r['id']; }, $plan['remove']));
if ((int) one($pdo, "SELECT COUNT(*) FROM inspection_reports WHERE id IN ($in) AND facility_id IN ($old)") === 0) {
    echo "The plan has run on the site (no planned row is where the plan found it): nothing to test on this copy.\n";
    exit($fail ? 1 : 0);
}
$pairs_before = (int) one($pdo, "SELECT COUNT(*) FROM (SELECT DISTINCT substr(f.program_name, 1, instr(f.program_name || '-', '-') - 1) lic, r.report_id FROM inspection_reports r JOIN inspection_facilities f ON f.id = r.facility_id)");
$reviewed = (int) one($pdo, "SELECT COUNT(DISTINCT finding_key) FROM inspection_highlights WHERE status <> 'pending'");
$facilities = (int) one($pdo, 'SELECT COUNT(*) FROM inspection_facilities');

$dry = kop_flclean_run($pdo, $plan, false);
$dry_f = kop_nvclean_finish($pdo, $plan, $dry, false);
check(!$dry['skipped'], 'dry run: every planned row is where the plan found it (' . implode('; ', array_slice($dry['skipped'], 0, 3)) . ')');
check((int) one($pdo, 'SELECT COUNT(*) FROM inspection_facilities') === $facilities, 'dry run writes nothing');
check($dry_f['removed'] === count($plan['remove']), 'dry run: every older row would go (' . $dry_f['removed'] . ')');
echo '     dry run: ' . json_encode($dry['stats']) . "\n";

$run = kop_flclean_run($pdo, $plan, true);
$fin = kop_nvclean_finish($pdo, $plan, $run, true);
echo '     applied: ' . json_encode($run['stats']) . ', removed ' . $fin['removed'] . ', renamed ' . $fin['renamed'] . "\n";
$moves_of = function ($st) { return array($st['moved'], $st['twins_folded'], $st['copied']); };
check($moves_of($run['stats']) === $moves_of($dry['stats']) && $fin['removed'] === $dry_f['removed'] && $fin['renamed'] === $dry_f['renamed'], 'apply does what the dry run said');
check((int) one($pdo, 'SELECT COUNT(*) FROM inspection_facilities') === $facilities - count($plan['remove']), 'one row left per licence');
check((int) one($pdo, "SELECT COUNT(*) FROM inspection_facilities WHERE state = 'NV' AND program_name GLOB '*[^0-9]*'") === 0, 'every NV row is on its bare licence number');
check((int) one($pdo, 'SELECT COUNT(*) FROM (SELECT facility_id, report_id FROM inspection_reports GROUP BY 1, 2 HAVING COUNT(*) > 1)') === 0, 'no report twice on one facility');
check((int) one($pdo, 'SELECT COUNT(*) FROM (SELECT DISTINCT f.program_name, r.report_id FROM inspection_reports r JOIN inspection_facilities f ON f.id = r.facility_id)') === $pairs_before, "every licence keeps every report it had ($pairs_before)");
check((int) one($pdo, 'SELECT COUNT(*) FROM inspection_reports WHERE facility_id NOT IN (SELECT id FROM inspection_facilities)') === 0, 'no report left on a removed row');
check((int) one($pdo, 'SELECT COUNT(*) FROM inspection_highlights WHERE report_id NOT IN (SELECT id FROM inspection_reports)') === 0, 'no orphan findings');
check((int) one($pdo, "SELECT COUNT(DISTINCT finding_key) FROM inspection_highlights WHERE status <> 'pending'") === $reviewed, "every reviewed finding is kept ($reviewed)");
$kept_pdf = (int) one($pdo, "SELECT COUNT(*) FROM inspection_reports WHERE categories_json LIKE '%archive_name%'");
check($kept_pdf > 0 || file_exists($mirror), "the current row's copies keep their PDF names ($kept_pdf)");
foreach ($fin['merged'] as $from => $to) {
    $ok = false;
    foreach ($plan['remove'] as $r) if ((int) $r['id'] === $from && (int) $r['merged_into'] === $to) $ok = true;
    if (!$ok) check(false, "removed $from merged into $to as the plan says");
}

$again = kop_flclean_run($pdo, $plan, false);
$again_f = kop_nvclean_finish($pdo, $plan, $again, false);
check($again['stats']['moved'] + $again['stats']['twins_folded'] === 0 && $again_f['removed'] === 0 && $again_f['renamed'] === 0,
      'a second run: nothing left to do');

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
