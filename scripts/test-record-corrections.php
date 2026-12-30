<?php
/**
 * The corrections log (inc/record-corrections.php): what counts as a
 * correction, what is never compared, the Undo checks, and that a save which
 * only re-normalizes a record logs nothing, over every record in tmp/prod.sqlite.
 *
 *   php -d extension=pdo_sqlite -d extension=mbstring scripts/test-record-corrections.php [--db=tmp/prod.sqlite] [--list]
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$args = getopt('', array('db::', 'list'));
$db_path = $args['db'] ?? (dirname(__DIR__) . '/tmp/prod.sqlite');
$list = isset($args['list']);

require __DIR__ . '/kop-test-harness.php';
require_once dirname(__DIR__) . '/inc/facility-store.php';
require_once dirname(__DIR__) . '/inc/record-corrections.php';

$failures = 0;
$check = function ($label, $ok, $detail = '') use (&$failures) {
    if (!$ok) $failures++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n";
};
$kinds = function (array $rows) {
    return array_map(function ($r) { return $r['label'] . ':' . $r['kind'] . ':' . $r['before'] . '>' . $r['after']; }, $rows);
};
$stored = function (array $rows) {
    return array_values(array_filter($rows, function ($r) { return $r['kind'] !== 'added'; }));
};

// --- what is a correction -----------------------------------------------------------
$a = kop_facility_blank_document();
$a['identification']['name'] = 'Pine Ridge Academy';
$a['identification']['otherNames'] = array('Pine Ridge');
$a['identification']['currentOperator'] = 'Acme Youth LLC';
$a['location']['street'] = '1 Main St';
$a['location']['city'] = 'Provo';
$a['location']['state'] = 'UT';
$a['operatingPeriod']['startYear'] = 1999;
$a['operatingPeriod']['status'] = 'Open';
$a['staff']['administrator'] = array(array('name' => 'Jane Roe', 'role' => 'Director', 'pastJobs' => ''));
$a['ttiPractices'] = array('hasLevelSystem' => true);
$a['survivorTestimony'] = array(array('text' => 'private words', 'publish' => false));
$a['notes'] = array('a note');

$b = $a;
$check('an unchanged record has no rows', kop_corrections_diff($a, $b) === array());

$b['operatingPeriod']['startYear'] = 2001;
$b['operatingPeriod']['endYear'] = 2015;
$rows = kop_corrections_diff($a, $b);
$check('a changed year is a correction', in_array('Year opened:changed:1999>2001', $kinds($rows), true), implode(' | ', $kinds($rows)));
$check('a year filled where there was none is only an addition', in_array('Year closed:added:>2015', $kinds($rows), true) && count($stored($rows)) === 1);

$b = $a;
$b['identification']['name'] = 'Pine Ridge School';
$b['identification']['pastNames'] = array('Pine Ridge Academy');
$rows = $stored(kop_corrections_diff($a, $b));
$check('a rename that keeps the old name as a past name is one row', count($rows) === 1 && $rows[0]['kind'] === 'changed', implode(' | ', $kinds($rows)));

$b = $a;
$b['identification']['currentOperator'] = '';
$b['identification']['pastOperators'] = array('Acme Youth LLC');
$rows = $stored(kop_corrections_diff($a, $b));
$check('a current operator filed as a past one is "moved"', count($rows) === 1 && $rows[0]['kind'] === 'moved'
    && $rows[0]['before'] === 'Acme Youth LLC (Operator)' && $rows[0]['after'] === 'Acme Youth LLC (Past operators)', implode(' | ', $kinds($rows)));

$b = $a;
$b['identification']['otherNames'] = array();
$b['staff']['administrator'] = array(array('name' => 'Jane Roe', 'role' => 'Admissions Director', 'pastJobs' => ''));
$b['ttiPractices'] = array();
$rows = $kinds($stored(kop_corrections_diff($a, $b)));
$check('a removed name is a correction', in_array('Other names:removed:Pine Ridge>', $rows, true), implode(' | ', $rows));
$check('a staff member\'s role that only gains words is new detail, not a correction', !preg_grep('/^Administrators:/', $rows), implode(' | ', $rows));
$check('an unticked practice is a correction', in_array('Practices:removed:Level system>', $rows, true));

// A staff entry made fuller (owner 2026-12-30, Crater Lake School): new detail, kept as an addition, never shown.
$p = $a;
$p['staff']['administrator'] = array(array('name' => 'Bobbi Trott Christensen', 'role' => 'Founder, President', 'personId' => 1998));
$q = $p;
$q['staff']['administrator'] = array(array('name' => 'Bobbi Christensen (formerly Bobbi Trott)', 'role' => 'Former Co-founder, Owner and President (1997, 2000, 2004)', 'personId' => 1998));
$rows = kop_corrections_diff($p, $q);
$check('a fuller name and role are one addition, nothing shown', $kinds($rows) === array('Administrators:added:Bobbi Trott Christensen (Founder, President)>Bobbi Christensen (formerly Bobbi Trott) (Former Co-founder, Owner and President (1997, 2000, 2004))')
    && !$stored($rows), implode(' | ', $kinds($rows)));
$r2 = $p;
$r2['staff']['administrator'][0]['role'] = 'Admissions Coordinator';
$check('a role that drops words is still a correction', $kinds($stored(kop_corrections_diff($p, $r2))) === array('Administrators:changed:Bobbi Trott Christensen (Founder, President)>Bobbi Trott Christensen (Admissions Coordinator)'));
$r3 = $p;
$r3['staff']['administrator'][0]['name'] = 'Roberta Smith';
$rows = $kinds($stored(kop_corrections_diff($p, $r3)));
$check('a different name is still a correction', $rows === array('Administrators:removed:Bobbi Trott Christensen (Founder, President)>'), implode(' | ', $rows));

$b = $a;
$b['location']['street'] = '9 Elm Rd';
$rows = $kinds($stored(kop_corrections_diff($a, $b)));
$check('an address change is one row', $rows === array('Address:changed:1 Main St, Provo, UT>9 Elm Rd, Provo, UT'), implode(' | ', $rows));

$b = $a;
$b['identification']['name'] = 'PINE RIDGE ACADEMY.';
$b['location']['city'] = ' Provo ';
$check('case, spacing and punctuation alone are not corrections', $stored(kop_corrections_diff($a, $b)) === array());

$b = $a;
$b['survivorTestimony'] = array();
$b['notes'] = array();
$b['provenance']['source'] = 'something else';
$b['documentFolderId'] = 77;
$check('testimony, notes, provenance and folders are never compared', kop_corrections_diff($a, $b) === array());

$op = array('operator' => array('name' => 'Acme Youth LLC', 'founded' => '1990', 'owners' => array('Big Fund'), 'keyStaff' => array('ceo' => 'Al Smith', 'founders' => array(), 'keyExecutives' => array())));
$op2 = $op;
$op2['operator']['founded'] = '1992';
$op2['operator']['owners'] = array();
$rows = $kinds($stored(kop_corrections_diff($op, $op2, 'company')));
$check('company records: a changed year and a removed owner', $rows === array('Founded:changed:1990>1992', 'Owners:removed:Big Fund>'), implode(' | ', $rows));

// --- the log -------------------------------------------------------------------------
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db = array('pdo' => $pdo, 'prefix' => 'wp_');
$pdo->exec(kop_corrections_create_sql(kop_corrections_table($db), '', true));
$count = function ($where = '1=1') use ($pdo) {
    return (int) $pdo->query('SELECT COUNT(*) FROM wp_kop_corrections WHERE ' . $where)->fetchColumn();
};

$b = $a;
$b['operatingPeriod']['startYear'] = 2001;
$b['operatingPeriod']['endYear'] = 2015;
$n = kop_corrections_with(array('via' => 'data-audit', 'batch' => 'data-audit:x', 'source_label' => 'A court filing', 'source_url' => 'https://example.org/c'),
    function () use ($db, $a, $b) { return kop_corrections_record($db, 'facility', 5, 'Pine Ridge Academy', $a, $b); });
$row = $pdo->query("SELECT * FROM wp_kop_corrections WHERE change_kind <> 'added'")->fetch(PDO::FETCH_ASSOC);
$check('one correction, the addition kept apart', $n === 1 && $count("change_kind <> 'added'") === 1 && $count("change_kind = 'added'") === 1);
$check('the row carries the context', $row['via'] === 'data-audit' && $row['batch'] === 'data-audit:x' && $row['source_url'] === 'https://example.org/c'
    && $row['before_value'] === '1999' && $row['after_value'] === '2001' && $row['field_label'] === 'Year opened');
$check('the context is gone after the call', kop_corrections_context()['batch'] === '');

kop_corrections_record($db, 'facility', 5, 'Pine Ridge Academy', $b, $a);
$check('an Undo (the value back, the new year off again) takes both back, adds nothing', $count() === 2 && $count('undone_at IS NOT NULL') === 2);

$c = $a;
$c['identification']['otherNames'] = array();
kop_corrections_record($db, 'facility', 5, 'Pine Ridge Academy', $a, $c);
$check('a removal is logged', $count('undone_at IS NULL') === 1);
kop_corrections_record($db, 'facility', 5, 'Pine Ridge Academy', $c, $a);
$check('putting the removed fact back marks it undone', $count('undone_at IS NULL') === 0 && $count() === 3);

$d = $a;
$d['operatingPeriod']['status'] = 'Closed';
kop_corrections_record($db, 'facility', 8, 'Later', $a, $d);
$pdo->exec("UPDATE wp_kop_corrections SET created_at = '2020-01-01 00:00:00' WHERE record_id = 8");
kop_corrections_record($db, 'facility', 8, 'Later', $d, $a);
$check('a change back made the next day is a correction of its own', $count("record_id = 8 AND undone_at IS NULL") === 2);

// A fuller staff entry, saved and then put back (both ways: a new name, and the same name with a longer role).
kop_corrections_record($db, 'facility', 10, 'Crater', $p, $q);
$check('a fuller staff entry logs no correction, one addition', $count("record_id = 10 AND change_kind <> 'added'") === 0 && $count('record_id = 10') === 1);
kop_corrections_record($db, 'facility', 10, 'Crater', $q, $p);
$check('putting it back shows nothing and takes the addition back', $count("record_id = 10 AND change_kind <> 'added'") === 0
    && $count("record_id = 10 AND undone_at IS NOT NULL") === 1);
$w = $p;
$w['staff']['administrator'][0]['role'] = 'Founder, President and Owner';
kop_corrections_record($db, 'facility', 11, 'Crater', $p, $w);
kop_corrections_record($db, 'facility', 11, 'Crater', $w, $p);
$check('a longer role put back shows nothing and takes the addition back', $count("record_id = 11 AND change_kind <> 'added'") === 0
    && $count("record_id = 11 AND undone_at IS NOT NULL") === 1, json_encode($pdo->query('SELECT change_kind, before_value, after_value, undone_at FROM wp_kop_corrections WHERE record_id = 11')->fetchAll(PDO::FETCH_ASSOC)));

kop_corrections_with(array('batch' => 'suggestion:9'), function () use ($db, $a, $c) {
    return kop_corrections_record($db, 'facility', 6, 'Other', $a, $c);
});
kop_corrections_undo_batch($db, 'suggestion:9');
$check('an Undo of a batch takes its rows back', $count("batch = 'suggestion:9' AND undone_at IS NOT NULL") === 1);

kop_corrections_with(array('log' => false), function () use ($db, $a, $c) {
    return kop_corrections_record($db, 'facility', 7, 'Quiet', $a, $c);
});
$check('a pass marked log => false logs nothing', $count('record_id = 7') === 0);

$pdo2 = new PDO('sqlite::memory:');
$pdo2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$check('no table: the save goes on, nothing logged', kop_corrections_record(array('pdo' => $pdo2, 'prefix' => ''), 'facility', 5, 'x', $a, $c) === 0);

// --- every record in the mirror: a save that only re-normalizes logs nothing ----------
if (!file_exists($db_path)) {
    echo "SKIP mirror checks: no $db_path (python ../kop-pipeline/scripts/sync-prod-sqlite.py)\n";
} else {
    $src = new PDO('sqlite:' . $db_path);
    $src->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $total = 0;
    $noisy = array();
    foreach ($src->query('SELECT id, unique_name, json_data FROM facilities_v2')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $doc = json_decode((string) $r['json_data'], true);
        if (!is_array($doc)) continue;
        $total++;
        $again = kop_facility_normalize(kop_facility_to_legacy($doc), array('facility_id' => (int) $r['id'], 'unique_name' => $r['unique_name']));
        $again['provenance'] = $doc['provenance'];
        $rows = $stored(kop_corrections_diff($doc, $again));
        if ($rows) $noisy[(int) $r['id']] = $kinds($rows);
    }
    $check("re-normalizing every record ($total) logs no correction", !$noisy, count($noisy) . ' records would log rows');
    if ($noisy && $list) {
        foreach (array_slice($noisy, 0, 25, true) as $id => $rows) echo "  #$id " . implode(' | ', $rows) . "\n";
    }
    $ops = 0;
    $noisy_ops = 0;
    foreach ($src->query('SELECT json_data FROM wpdl_kop_operators')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $json = json_decode((string) $r['json_data'], true);
        if (!is_array($json) || !is_array($json['operator'] ?? null)) continue;
        $ops++;
        $again = $json;
        $again['operator'] = kop_facility_operator_block($json['operator']) ?? array();
        if ($stored(kop_corrections_diff($json, $again, 'company'))) $noisy_ops++;
    }
    $check("re-shaping every company record ($ops) logs no correction", $noisy_ops === 0, $noisy_ops . ' would log rows');
}

echo $failures ? "\n$failures FAILED\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
