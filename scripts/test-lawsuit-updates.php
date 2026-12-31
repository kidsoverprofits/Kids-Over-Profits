<?php
/**
 * seeds/lawsuit-updates.json, run on an in-memory copy of the lawsuit tables from tmp/prod.sqlite
 * before it is pushed (a push is the deploy, and the deploy runs it on the live database):
 *
 *   - every update, unpublish_duplicates and merge_duplicates entry finds its rows (nothing skipped);
 *   - each dropped duplicate is set to rejected, never deleted, and its sources, documents and
 *     facility and news link rows end up on the kept row;
 *   - no row is deleted by an unpublish, and running the file a second time changes nothing;
 *   - afterwards no docket number is held by two rows still on the site, other than the ones listed
 *     in $known_left below.
 *
 * --diff=<file> writes every changed row, field by field (before -> after), for the owner to read.
 *
 *   php -d extension=pdo_sqlite -d extension=mbstring scripts/test-lawsuit-updates.php [--db=tmp/prod.sqlite] [--diff=out.txt]
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}
$root = dirname(__DIR__);
$args = getopt('', array('db::', 'diff::'));
$mirror = $args['db'] ?? ($root . '/tmp/prod.sqlite');

$fails = 0;
function check($ok, $label, $detail = '') {
    global $fails;
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n";
    if (!$ok) $fails++;
}

$spec = json_decode((string) file_get_contents($root . '/seeds/lawsuit-updates.json'), true);
check(is_array($spec) && !empty($spec['version']), 'seeds/lawsuit-updates.json reads, with a version');
// A row is found by its case number however the court writes it (a New York index number has a slash).
define('ABSPATH', $root . '/');
require_once $root . '/inc/lawsuit-updates.php';
$mini = new PDO('sqlite::memory:');
$mini->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$mini->exec('CREATE TABLE lawsuits (id INTEGER PRIMARY KEY, case_name TEXT, case_number TEXT, publication_status TEXT)');
$add = $mini->prepare("INSERT INTO lawsuits (case_name, case_number, publication_status) VALUES (?, ?, 'published')");
$numbers = array('57585/2020' => '57585/2020', '61082/2021' => '61082/2021', '1:21-cv-00848-RJJ-RSK' => '21-cv-848', '200500204' => '200500204');
foreach (array_keys($numbers) as $n) $add->execute(array('Case ' . $n, (string) $n));
foreach ($numbers as $stored => $asked) {
    $rows = kop_lawsuit_rows_by_docket($mini, (string) $asked);
    check(count($rows) === 1 && $rows[0]['case_number'] === (string) $stored, "case number $asked finds only its own row");
}
if (!file_exists($mirror)) {
    echo "SKIP the mirror checks: no $mirror (python ../kop-pipeline/scripts/sync-prod-sqlite.py)\n";
    exit($fails ? 1 : 0);
}

/** The scratch copy, with the MySQL words the seed uses turned into SQLite's. */
class KOP_Lawsuit_Test_PDO extends PDO {
    private function fix($sql) {
        return preg_replace('/^\s*UPDATE\s+IGNORE\b/i', 'UPDATE OR IGNORE', (string) $sql);
    }
    public function prepare(string $query, array $options = array()): PDOStatement|false {
        return parent::prepare($this->fix($query), $options);
    }
}

$pdo = new KOP_Lawsuit_Test_PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec("ATTACH DATABASE 'file:" . str_replace('\\', '/', $mirror) . "?mode=ro' AS prod");
foreach (array('lawsuits', 'lawsuit_facility_links', 'lawsuit_news_links', 'facilities_v2') as $t) {
    $sql = $pdo->query("SELECT sql FROM prod.sqlite_master WHERE type = 'table' AND name = '$t'")->fetchColumn();
    if (!$sql) continue;
    $pdo->exec($sql);
    $pdo->exec("INSERT INTO main.\"$t\" SELECT * FROM prod.\"$t\"");
}
// The link tables' unique key (lawsuit_id, facility_id) / (lawsuit_id, news_id), which the mirror keeps as plain indexes.
$pdo->exec('CREATE UNIQUE INDEX t_lfl ON lawsuit_facility_links (lawsuit_id, facility_id)');
$pdo->exec('CREATE UNIQUE INDEX t_lnl ON lawsuit_news_links (lawsuit_id, news_id)');
$pdo->exec('DETACH DATABASE prod');

$GLOBALS['kop_test_options'] = array();
function add_action() {}
function add_filter() {}
function get_option($k, $d = false) { return $GLOBALS['kop_test_options'][$k] ?? $d; }
function update_option($k, $v) { $GLOBALS['kop_test_options'][$k] = $v; return true; }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function get_stylesheet_directory() { return dirname(__DIR__); }

$snapshot = function () use ($pdo) {
    $out = array();
    foreach ($pdo->query('SELECT * FROM lawsuits ORDER BY id')->fetchAll() as $r) $out[(int) $r['id']] = $r;
    return $out;
};
$link_rows = function ($table, $col) use ($pdo) {
    $out = array();
    foreach ($pdo->query("SELECT lawsuit_id, $col FROM $table")->fetchAll(PDO::FETCH_NUM) as $r) $out[(int) $r[0]][] = (int) $r[1];
    return $out;
};
$before = $snapshot();
$fac_before = $link_rows('lawsuit_facility_links', 'facility_id');
$news_before = $link_rows('lawsuit_news_links', 'news_id');

$done = array();
$ok = kop_apply_lawsuit_spec($pdo, $spec, $done);
check($ok !== false, 'the file runs without a query error');
check(empty($done['skipped']), 'every update finds its row', json_encode($done['skipped'] ?? array()));
check(empty($done['dupes_skipped']), 'every unpublish_duplicates entry finds its rows', json_encode($done['dupes_skipped'] ?? array()));
check(empty($done['merge_skipped']), 'every merge_duplicates entry finds its rows', json_encode($done['merge_skipped'] ?? array()));
$after = $snapshot();

// ---- Unpublished duplicates --------------------------------------------------------
$dec = function ($v) { $d = json_decode((string) $v, true); return is_array($d) ? $d : array(); };
$fac_after = $link_rows('lawsuit_facility_links', 'facility_id');
$news_after = $link_rows('lawsuit_news_links', 'news_id');
$merged = array_flip(array_map(function ($r) { return (int) $r['row']['id']; }, (array) get_option('kop_lawsuit_merges_log', array())));
foreach ((array) ($spec['unpublish_duplicates'] ?? array()) as $e) {
    $k = (int) $e['keep']['id'];
    foreach ($e['drop'] as $d) {
        $i = (int) $d['id'];
        check(isset($after[$i]), "#$i is kept in the table (unpublished, not deleted)");
        check(($after[$i]['publication_status'] ?? '') === 'rejected', "#$i is off the site (rejected)");
        foreach (array('source_urls', 'document_urls') as $col) {
            $lost = array_diff($dec($before[$i][$col]), $dec($after[$k][$col]));
            check(!$lost, "#$i: its $col are on #$k", implode(' ', $lost));
        }
        $lost = array_diff($fac_before[$i] ?? array(), $fac_after[$k] ?? array());
        check(!$lost, "#$i: its facility links are on #$k", implode(',', $lost));
        $lost = array_diff($news_before[$i] ?? array(), $news_after[$k] ?? array());
        check(!$lost, "#$i: its news links are on #$k", implode(',', $lost));
    }
}
$gone = array_diff_key($before, $after);
check(count($gone) === count(array_intersect_key($gone, $merged)), 'no row is deleted except by merge_duplicates', implode(',', array_keys(array_diff_key($gone, $merged))));

// ---- A second run changes nothing ----------------------------------------------------
$done2 = array();
kop_apply_lawsuit_spec($pdo, $spec, $done2);
$again = $snapshot();
$changed = array();
foreach ($again as $i => $r) {
    foreach ($r as $c => $v) if ($c !== 'reviewer_notes' && ($after[$i][$c] ?? null) !== $v) $changed[] = "#$i $c";
    if ($r['reviewer_notes'] !== $after[$i]['reviewer_notes']) $changed[] = "#$i reviewer_notes";
}
check(!$changed, 'running the file again under a later version changes nothing', implode(', ', array_slice($changed, 0, 6)));

// ---- Docket numbers still held twice on the site ----------------------------------------
$live = array('published', 'approved', 'pending', 'draft');
$by_key = array();
foreach ($after as $i => $r) {
    if (!in_array($r['publication_status'], $live, true)) continue;
    $key = kop_lawsuit_docket_key(str_replace(array("\u{2011}", "\u{2010}", "\u{2013}"), '-', (string) $r['case_number']));
    if ($key !== '') $by_key[$key][] = $i;
}
$left = array_filter($by_key, function ($ids) { return count($ids) > 1; });
$known_left = array();   // docket key => why two rows stay (none expected)
$unexpected = array_diff_key($left, $known_left);
check(!$unexpected, 'no docket number is held by two rows on the site or waiting', json_encode($unexpected));

// ---- The owner's diff ------------------------------------------------------------------
if (!empty($args['diff'])) {
    $lines = array();
    foreach ($after as $i => $r) {
        $b = $before[$i] ?? null;
        $cols = array();
        foreach ($r as $c => $v) {
            if ($b !== null && (string) $b[$c] === (string) $v) continue;
            if ($c === 'reviewer_notes') {
                $v = substr((string) $v, strlen((string) ($b[$c] ?? '')));
                $cols[] = "    + reviewer_notes: " . trim($v);
                continue;
            }
            $cols[] = "    $c: " . json_encode($b[$c] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                . "\n      -> " . json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $fl = array_diff($fac_after[$i] ?? array(), $fac_before[$i] ?? array());
        if ($fl) $cols[] = '    + facility links moved here: ' . implode(', ', $fl);
        $nl = array_diff($news_after[$i] ?? array(), $news_before[$i] ?? array());
        if ($nl) $cols[] = '    + news links moved here: ' . count($nl);
        if ($cols) $lines[] = "#$i " . ($b['case_name'] ?? '(new)') . "\n" . implode("\n", $cols);
    }
    foreach ($gone as $i => $r) $lines[] = "#$i " . $r['case_name'] . "\n    DELETED (merge_duplicates)";
    file_put_contents($args['diff'], implode("\n\n", $lines) . "\n");
    echo count($lines) . " changed rows written to {$args['diff']}\n";
}

echo ($fails ? "$fails FAILED" : 'all passed') . "\n";
exit($fails ? 1 : 0);
