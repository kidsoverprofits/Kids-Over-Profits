<?php
/**
 * Offline checks for the news closure pipeline (inc/closure-reports.php) and
 * the network map's live status layer (kop_network_map_status_overrides() in
 * inc/network-map.php), against the production mirror in tmp/prod.sqlite.
 *
 *   php scripts/test-closure-reports.php [--db=tmp/prod.sqlite]
 *
 * No Groq calls: the model's reply is faked. The confirm and undo document
 * changes run on real facility documents and must pass the facility
 * validator; the writes themselves (MySQL locks) are not exercised here.
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$args = getopt('', array('db::'));
$db_path = $args['db'] ?? (dirname(__DIR__) . '/tmp/prod.sqlite');
if (!file_exists($db_path)) {
    fwrite(STDERR, "No mirror at $db_path (run scripts/sync-prod-sqlite.py).\n");
    exit(2);
}

// The mirror holds writes = v2, but kop_migration_tables_exist() asks MySQL's
// SHOW TABLES, which SQLite cannot answer, so the alias index would be built
// from the frozen facilities_master. Read the switch as production does.
function kop_v2_writes_active(PDO $pdo, $prefix, $refresh = false) {
    $s = $pdo->query("SELECT state_value FROM {$prefix}kop_migration_state WHERE state_key = 'writes'")->fetchColumn();
    return $s && (json_decode($s, true)['mode'] ?? '') === 'v2';
}
require __DIR__ . '/kop-test-harness.php';
require_once dirname(__DIR__) . '/inc/closure-reports.php';

$failures = 0;
$check = function ($label, $ok, $detail = '') use (&$failures) {
    if (!$ok) $failures++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n";
};

// ---------------------------------------------------------------------------
echo "-- Which articles go to Groq --\n";
$news = $pdo->query("SELECT id, article_title, summary, article_type, status FROM news_submissions")->fetchAll(PDO::FETCH_ASSOC);
$gated = array();
foreach ($news as $n) {
    if (!in_array($n['status'], array('rejected', 'deleted', 'promotional'), true) && kop_closure_article_mentions_closure($n)) {
        $gated[(int) $n['id']] = $n['article_title'];
    }
}
printf("  %d of %d articles pass the closure gate\n", count($gated), count($news));
$check('every article typed "closure" passes', !array_filter($news, static function ($n) {
    return $n['article_type'] === 'closure' && !kop_closure_article_mentions_closure($n);
}));
$check('"Asheville Academy closes after license surrender" passes', kop_closure_article_mentions_closure(array(
    'article_type' => 'general', 'article_title' => 'Asheville Academy closes after license surrender', 'summary' => '')));
$check('"Pearl Youth Residence to close in November" passes', kop_closure_article_mentions_closure(array(
    'article_type' => 'general', 'article_title' => 'Pearl Youth Residence to close in November', 'summary' => '')));
$check('a lawsuit article with no closure words is left out', !kop_closure_article_mentions_closure(array(
    'article_type' => 'lawsuit', 'article_title' => 'Former students sue academy over restraint', 'summary' => 'The suit alleges staff used prone restraint.')));
$check('"closet" and "disclosed" do not count', !kop_closure_article_mentions_closure(array(
    'article_type' => 'general', 'article_title' => 'Records disclosed', 'summary' => 'Children were locked in a closet.')));
$check('the hash moves when the summary does',
    kop_closure_news_hash(array('article_title' => 'a', 'summary' => 'b')) !== kop_closure_news_hash(array('article_title' => 'a', 'summary' => 'c')));

// ---------------------------------------------------------------------------
echo "-- Reading the model's reply --\n";
$linked = array(array('id' => 11, 'unique_name' => 'Alpha Academy', 'city' => 'X', 'state' => 'UT', 'status' => 'Open'));
$reply = json_encode(array('closures' => array(
    array('program' => 'Alpha Academy', 'facilityId' => 11, 'location' => 'X, UT', 'stage' => 'closed', 'date' => '2025-06-01', 'quote' => 'Alpha Academy closed its doors on June 1.'),
    array('program' => 'alpha academy', 'facilityId' => 11, 'stage' => 'closing'),
    array('program' => 'Beta Ranch', 'facilityId' => 99, 'stage' => 'ordered_closed', 'date' => 'June 2025'),
    array('program' => 'Gamma House', 'stage' => 'threatened'),
    array('program' => '', 'stage' => 'closed'),
    array('program' => 'Delta', 'stage' => 'SUSPENDED', 'date' => '1890'),
)));
$parsed = kop_closure_parse_reply("Here you go:\n```json\n" . $reply . "\n```", $linked);
$check('reply parses through a code fence', is_array($parsed));
$check('unknown stages and empty names dropped, repeats collapsed', array_column($parsed, 'program') === array('Alpha Academy', 'Beta Ranch', 'Delta'),
    implode(', ', array_column($parsed, 'program')));
$check('an id from the article\'s links is kept', $parsed[0]['facility_id'] === 11);
$check('an id the model was not given is cleared', $parsed[1]['facility_id'] === null);
$check('dates cleaned: ISO kept, prose and 1890 dropped', $parsed[0]['date'] === '2025-06-01' && $parsed[1]['date'] === '' && $parsed[2]['date'] === '');
$check('stage case folded', $parsed[2]['stage'] === 'suspended');
$check('no closures array is unreadable', kop_closure_parse_reply('{"answer":"none"}', $linked) === null);
$check('an empty list is a clean "none"', kop_closure_parse_reply('{"closures":[]}', $linked) === array());
$check('YYYY-MM kept', kop_closure_clean_date('2024-11') === '2024-11');
$check('closed facilities do not create another review alert',
    kop_closure_classify_report(11, 'Closed', 'Suspended') === 'already');
$check('an open facility still needs review',
    kop_closure_classify_report(11, 'Open', 'Closed') === 'pending');
$check('unmatched reports still need review',
    kop_closure_classify_report(null, null, 'Closed') === 'unmatched');

$text = 'LEBANON, Ind. - The Refuge Girls Academy closed last week, the ministry said. “We made the difficult decision,” a spokesperson wrote.';
$check('a copied quote is found', kop_closure_quote_found('The Refuge Girls Academy closed last week, the ministry said.', $text));
$check('a re-punctuated quote is found', kop_closure_quote_found('the refuge girls academy closed last week -- the ministry said', $text));
$check('a made-up quote is not', !kop_closure_quote_found('The Refuge Girls Academy was shut down by the state.', $text));
$check('a three-word quote is not enough', !kop_closure_quote_found('Refuge Girls Academy', $text));

$prompt = kop_closure_build_prompt(array('article_title' => 'T', 'publication_name' => 'P', 'publication_date' => '2025-01-02',
    'article_url' => 'https://example.org/a', 'summary' => 'S'), $linked, 'body text');
$check('prompt lists the linked facilities with ids', strpos($prompt, "11 | Alpha Academy | X, UT | Open") !== false);
$check('prompt carries the article text and the leave-out rules', strpos($prompt, 'body text') !== false && strpos($prompt, 'Leave out') !== false);

// A new article waits for the hourly enrich, whose headline, summary or type would change its hash (and the local
// AI job's key) after the scan read it (2026-12-24).
$now = strtotime('2026-12-20 20:00:00 UTC');
$fresh_row = array('status' => 'submitted', 'created_at' => '2026-12-20 19:31:52', 'article_title' => 'A title',
    'article_url' => 'https://example.org/a', 'article_type' => 'general', 'summary' => '', 'json_data' => '{}');
$check('a submitted article the enrich has not read waits', kop_closure_waits_for_enrich($fresh_row, $now));
$check('...not once the enrich has read it', !kop_closure_waits_for_enrich(array_merge($fresh_row, array('json_data' => '{"_kop_ai_backfilled_at":"2026-12-20T20:25:23+00:00"}')), $now));
$check('...not past twelve hours, when its read may have failed for good', !kop_closure_waits_for_enrich($fresh_row, $now + 13 * 3600));
$check('...and never once reviewed', !kop_closure_waits_for_enrich(array_merge($fresh_row, array('status' => 'approved')), $now));
// kop_closure_articles_to_scan() asks MySQL's SHOW TABLES, so on the mirror only its columns are checked.
$cols = array_column($pdo->query('PRAGMA table_info(news_submissions)')->fetchAll(PDO::FETCH_ASSOC), 'name');
$missing = array_diff(array('created_at', 'author', 'article_location', 'tags', 'facilities_mentioned', 'staff_mentioned',
    'survivors_mentioned', 'content_warnings', 'json_data', 'status'), $cols);
$check('news_submissions has every column the scan list now reads', !$missing, implode(', ', $missing));

// ---------------------------------------------------------------------------
echo "-- Matching the article's name to a facility --\n";
require_once dirname(__DIR__) . '/api/facility-aliases.php';
$alias_index = null;
foreach (array('Asheville Academy for Girls', 'The Refuge Girls Academy', 'Pearl Youth Residence', 'Provo Canyon School') as $name) {
    $fid = kop_closure_resolve_facility($pdo, array('program' => $name, 'facility_id' => null), $alias_index);
    $row = $fid ? $pdo->query('SELECT unique_name, status FROM facilities_v2 WHERE id = ' . (int) $fid)->fetch(PDO::FETCH_ASSOC) : null;
    echo '  ' . $name . ' -> ' . ($row ? "#$fid {$row['unique_name']} ({$row['status']})" : 'no match') . "\n";
}
$fid = kop_closure_resolve_facility($pdo, array('program' => 'Asheville Academy for Girls', 'facility_id' => null), $alias_index);
$check('a facility named in an article resolves to facilities_v2', $fid !== null);
$check('a name nobody has stays unmatched', kop_closure_resolve_facility($pdo, array('program' => 'Zzyzx Imaginary Ranch For Teens', 'facility_id' => null), $alias_index) === null);

// ---------------------------------------------------------------------------
echo "-- Confirm and undo on real documents --\n";
$load = static function ($sql) use ($pdo) {
    $row = $pdo->query($sql)->fetch(PDO::FETCH_ASSOC);
    return $row ? array((int) $row['id'], json_decode($row['json_data'], true)) : array(0, null);
};
list($open_id, $open_doc) = $load("SELECT id, json_data FROM facilities_v2 WHERE status = 'Open' AND end_year IS NULL ORDER BY id LIMIT 1");
$report = array('stage' => 'closed', 'target_status' => 'Closed', 'closure_date' => '2025-06-01', 'publication_name' => 'Example News',
    'article_title' => 'Alpha Academy closes', 'publication_date' => '2025-06-02', 'article_url' => 'https://example.org/a');
$note = kop_closure_source_note($report);
$check('the note names the outlet, title, date and URL',
    $note === 'Closed (2025-06-01) per news report: Example News, "Alpha Academy closes", 2025-06-02 https://example.org/a', $note);

list($doc, $prev_status, $prev_end) = kop_closure_doc_apply($open_doc, 'Closed', 2025, $note);
$errors = array_filter(kop_facility_validate($doc), static function ($v) { return $v['severity'] === 'error'; });
$check("confirm on #$open_id: status Closed, end year 2025, note added",
    $doc['operatingPeriod']['status'] === 'Closed' && $doc['operatingPeriod']['endYear'] === 2025 && in_array($note, $doc['operatingPeriod']['notes'], true));
$check('the confirmed document passes the facility validator', !$errors, $errors ? json_encode(array_values($errors)[0]) : '');
$check('previous status and end year recorded', $prev_status === 'Open' && $prev_end === null);
list($again) = kop_closure_doc_apply($doc, 'Closed', 2025, $note);
$check('confirming twice does not repeat the note', count(array_keys($again['operatingPeriod']['notes'], $note, true)) === 1);

$applied = array_merge($report, array('previous_status' => $prev_status, 'previous_end_year' => $prev_end, 'applied_note' => $note));
$undone = kop_closure_doc_undo($doc, $applied);
$current = kop_closure_rewrite_period($open_doc, static function ($op) { return $op; });
// Schema 3 only adds these, empty; everything the record holds comes through.
$v3 = array('schema_version' => 1, 'targetedDiagnoses' => 1, 'targetedBehaviors' => 1, 'ttiPractices' => 1, 'survivorTestimony' => 1);
// Fields added since (legalName, dbaNames, registrants) also come in empty.
$drop_new_empty = static function ($new, $old) use (&$drop_new_empty) {
    foreach ($new as $k => $v) {
        if (!array_key_exists($k, (array) $old)) {
            if ($v === '' || $v === array() || $v === null) unset($new[$k]);
        } elseif (is_array($v) && is_array($old[$k])) {
            $new[$k] = $drop_new_empty($v, $old[$k]);
        }
    }
    return $new;
};
$check('an untouched rewrite changes nothing but the schema upgrade', kop_facility_same_document(
    array_diff_key($open_doc, $v3), array_diff_key($drop_new_empty($current, $open_doc), $v3)));
$check('undo gives back the original document', kop_facility_same_document($current, $undone));
$check('provenance survives the rewrite', $doc['provenance'] === $open_doc['provenance']);

$edited = $doc;
$edited['operatingPeriod']['status'] = 'Transferred';
$check('undo leaves a status someone changed since', kop_closure_doc_undo($edited, $applied)['operatingPeriod']['status'] === 'Transferred');

list($dated_id, $dated_doc) = $load("SELECT id, json_data FROM facilities_v2 WHERE status = 'Open' AND end_year IS NOT NULL ORDER BY id LIMIT 1");
if ($dated_doc) {
    $had = $dated_doc['operatingPeriod']['endYear'];
    list($doc2, , $prev_end2) = kop_closure_doc_apply($dated_doc, 'Closed', 2025, $note);
    $check("an end year entered by hand wins (#$dated_id keeps $had)", $doc2['operatingPeriod']['endYear'] === $had && $prev_end2 === (int) $had);
    $undone2 = kop_closure_doc_undo($doc2, array_merge($applied, array('previous_end_year' => $prev_end2)));
    $check('and undo keeps it', $undone2['operatingPeriod']['endYear'] === $had);
}

// ---------------------------------------------------------------------------
echo "-- Network map follows facilities_v2 --\n";
$graph = kop_network_map_graph();
$overrides = kop_network_map_status_overrides();
$expected = array();
foreach ($graph['nodes'] as $n) {
    $f = (int) ($n['facilityId'] ?? 0);
    $bucket = kop_network_map_status_bucket($n['status'] ?? '');
    if ($f > 0 && ($bucket === 'open' || $bucket === 'unknown')
        && $pdo->query('SELECT status FROM facilities_v2 WHERE id = ' . $f)->fetchColumn() === 'Closed') {
        $expected[$f] = 'closed';
    }
}
ksort($expected);
$got = $overrides;
ksort($got);
printf("  %d map names drawn open or blank are Closed in facilities_v2\n", count($overrides));
$check('overrides are exactly the open/blank names Closed in the data', $got === $expected);
// A facility's old, rebranded name shares its id with the open one.
$never = 0;
$shared = 0;
foreach (kop_network_map_apply_status_overrides($graph['nodes'], $overrides) as $i => $n) {
    $was = $graph['nodes'][$i]['status'] ?? '';
    if (in_array(kop_network_map_status_bucket($was), array('closed', 'rebranded'), true)) {
        if (($n['status'] ?? '') !== $was) $never++;
        if (isset($overrides[(int) ($n['facilityId'] ?? 0)])) $shared++;
    }
}
$check('a closed or rebranded name is never touched', $never === 0, "$shared share an id with an overridden name");
$check('cached read returns the same map', kop_network_map_status_overrides() === $overrides);
$check('config carries the overrides', (array) kop_network_map_config()['statusOverrides'] === $overrides);

if ($overrides) {
    $fid = (int) array_key_first($overrides);
    $node_id = null;
    foreach ($graph['nodes'] as $n) {
        if ((int) ($n['facilityId'] ?? 0) === $fid) { $node_id = $n['id']; break; }
    }
    $slice = kop_network_map_slice($node_id);
    $in = null;
    foreach ($slice['nodes'] ?? array() as $n) {
        if ($n['id'] === $node_id) $in = $n;
    }
    $check("the facility page map draws $node_id closed", $in && $in['status'] === 'closed', $in ? 'status ' . $in['status'] : 'not in slice');
}
$nodes = array(array('id' => 'a', 'facilityId' => 5, 'status' => 'open'), array('id' => 'b', 'status' => ''));
$check('apply writes only the listed facilities', kop_network_map_apply_status_overrides($nodes, array(5 => 'closed')) ===
    array(array('id' => 'a', 'facilityId' => 5, 'status' => 'closed'), array('id' => 'b', 'status' => '')));

// ---------------------------------------------------------------------------
echo "-- Names that name no program --\n";
// From the queue as it stood on 2026-10-20: the first list was waiting for review.
foreach (array('youth facility', 'mental health center', 'juvenile boot camps', 'Missouri boarding school', 'South Dakota boot camp',
        'treatment center in Raeford', 'youth detention center', 'Group Home', "girls' boot camp at Plankinton",
        'unlicensed Christian boarding school in Missouri', 'Massachusetts psychiatric hospital',
        'adult day-care therapy and counseling center on 8th Avenue', 'Residential Charter School for Teen Mothers') as $n) {
    $check("\"$n\" names no program", kop_closure_is_vague_name($n));
}
foreach (array('Sequel', 'Milestones', 'Ascent', 'Iowa Juvenile Home at Toledo', 'Plankinton Training School', 'Lincoln Hills School for Boys',
        'Teen Mentor', 'Dundee Ranch', 'Paulding Regional Youth Detection Center', 'Bay County boot camp', 'CEDU', 'Straight Inc.',
        'Academy at Ivy Ridge', 'Academy at Canyon Creek', 'Youth Center at Beloit', 'Youth Rehabilitation and Treatment Center in Geneva') as $n) {
    $check("\"$n\" is a name", !kop_closure_is_vague_name($n));
}
$check('a state from "Macon, GA"', kop_closure_location_state('Macon, GA') === 'GA');
$check('a state from "Grand Forks, North Dakota"', kop_closure_location_state('Grand Forks, North Dakota') === 'ND');
$check('West Virginia is not Virginia', kop_closure_location_state('Wheeling, West Virginia') === 'WV');
$check('"Costa Rica" names no state', kop_closure_location_state('Tárcoles de Garabito, Costa Rica') === '');

echo "-- Old suspensions --\n";
$check('a suspension in 2010 is old', kop_closure_classify_report(5, 'Open', 'Suspended', '2010-08-19') === 'old');
$check('a suspension this month waits', kop_closure_classify_report(5, 'Open', 'Suspended', gmdate('Y-m')) === 'pending');
$check('an old closure of an open record still waits (the record may be wrong)', kop_closure_classify_report(5, 'Open', 'Closed', '2005-03') === 'pending');
$check('a Closed record is already recorded, suspended or not', kop_closure_classify_report(5, 'Closed', 'Suspended', '') === 'already');

echo "-- The same name told again --\n";
$check('"CEDU Education schools" is the same name as "CEDU"', kop_closure_same_name_key('CEDU Education schools') === kop_closure_same_name_key('CEDU'));
$check('"Lincoln Hills Youth Prison" is "Lincoln Hills"', kop_closure_same_name_key('Lincoln Hills Youth Prison') === kop_closure_same_name_key('Lincoln Hills'));
$check('"Copper Lake" is not "Copper Hills"', kop_closure_same_name_key('Copper Lake School') !== kop_closure_same_name_key('Copper Hills Youth Center'));
$check('a name of descriptors alone has no key', kop_closure_same_name_key('youth facility') === '');
$check('the same closure year repeats a dismissed report, whatever the news date', kop_closure_repeats_dismissed('2005-04', '2026-01-01', '2005-03-28', '2010-05-01'));
$check('another closure year does not', !kop_closure_repeats_dismissed('2019', '2019-06-01', '2005-03-28', '2010-05-01'));
$check('no dates: newer news than the dismissed one waits', !kop_closure_repeats_dismissed('', '2026-01-01', '', '2010-05-01'));
$check('no dates: older news is a repeat', kop_closure_repeats_dismissed('', '2009-01-01', '', '2010-05-01'));

echo "-- A record from the article's links must be the one the report names --\n";
// DJJ's page for Okaloosa Youth Academy: "You will pass ... Okaloosa Youth Development Center on your left ... The road
// will dead end at the facility": two programs, and the Development Center's 2017 closure is not the Academy's.
$fit_index = null;
foreach (array(
    array('Okaloosa Youth Development Center', 11120, false),
    array('Bernalillo Academy', 12748, false),                        // the model swapped two linked records
    array('Mohican Young Star Academy', 100760, true),                // a past name on the record
    array('Never Give Up Youth Healing Center', 12420, true),         // "Services" is no kind of place
    array('Realations Group Home', 13587, true),                      // a misspelling
    array('J. DeWeese Carter Youth Facility', 13740, true),           // nor is "Facility"
    array('Parmadale Institute residential treatment center', 13271, true),   // RTC
    array('youth facility', 11120, true),                             // descriptor words alone: the link decides
) as $c) {
    if (!$pdo->query('SELECT 1 FROM facilities_v2 WHERE id = ' . (int) $c[1])->fetchColumn()) continue;
    $check('"' . $c[0] . '" ' . ($c[2] ? 'fits' : 'does not fit') . ' #' . $c[1], kop_closure_name_fits_record($pdo, $c[0], $c[1], $fit_index) === $c[2]);
}
// A name two states' records share goes by the report's state: Excelsior Youth Center in Aurora, CO is #12639, not
// Spokane's (2026-12-04: it fell to unmatched, the shared name being left out of the exact names).
if ($pdo->query('SELECT 1 FROM facilities_v2 WHERE id = 12639')->fetchColumn()) {
    $got = kop_closure_resolve_facility($pdo, array('program' => 'Excelsior Youth Center', 'location' => 'Aurora, Colorado', 'facility_id' => null), $fit_index);
    $check('"Excelsior Youth Center" in Aurora, Colorado is #12639', $got === 12639, var_export($got, true));
    $got = kop_closure_resolve_facility($pdo, array('program' => 'Excelsior Youth Center', 'location' => '', 'facility_id' => null), $fit_index);
    $check('...and with no place it stays unresolved', $got === null, var_export($got, true));
}

if ($pdo->query("SELECT name FROM sqlite_master WHERE name = 'facility_closure_reports'")->fetchColumn()) {
    echo "-- The waiting queue settled again (rolled back) --\n";
    $before = $pdo->query("SELECT id, program_name, location, status, facility_id FROM facility_closure_reports WHERE status IN ('pending','unmatched')")->fetchAll(PDO::FETCH_ASSOC);
    $pdo->beginTransaction();
    // As an earlier, looser pass left them on the live site: a generic name
    // and a closure of an Open record put away as already recorded, and one
    // the owner marked by hand, which stays.
    $planted = array();
    foreach (array(array('girls program', 'already'), array('Sequel Pompano Youth Treatment Center', 'already')) as $p) {
        $id = $pdo->query('SELECT r.id FROM facility_closure_reports r WHERE r.program_name = ' . $pdo->quote($p[0]) . ' AND r.reviewed_at IS NULL ORDER BY r.id LIMIT 1')->fetchColumn();
        if ($id) {
            $pdo->exec("UPDATE facility_closure_reports SET status = '{$p[1]}' WHERE id = " . (int) $id);
            $planted[$p[0]] = (int) $id;
        }
    }
    $hand = (int) $pdo->query("SELECT id FROM facility_closure_reports WHERE status = 'duplicate' AND reviewed_at IS NOT NULL ORDER BY id LIMIT 1")->fetchColumn();
    $moved = kop_closure_resettle_open($pdo);
    $after = array();
    foreach ($pdo->query('SELECT id, status, facility_id FROM facility_closure_reports') as $r) $after[(int) $r['id']] = $r;
    $pdo->rollBack();
    if (isset($planted['girls program'])) $check('"girls program" put away as already is vague now', $after[$planted['girls program']]['status'] === 'vague', $after[$planted['girls program']]['status']);
    if (isset($planted['Sequel Pompano Youth Treatment Center'])) {
        $a = $after[$planted['Sequel Pompano Youth Treatment Center']];
        $check('a closure of an Open record put away as already waits again', in_array($a['status'], array('pending', 'duplicate'), true), $a['status'] . ' #' . $a['facility_id']);
    }
    if ($hand) $check('a status the owner gave is left alone', $after[$hand]['status'] === 'duplicate');
    printf("  %d waiting before, moved: %s\n", count($before), json_encode($moved));
    $by = array();
    foreach ($before as $r) {
        $a = $after[(int) $r['id']];
        $by[$r['program_name']] = $a['status'] . ($a['facility_id'] ? ' #' . $a['facility_id'] : '');
        if (getenv('KOP_SHOW')) printf("  %-10s -> %-10s %s (%s)%s\n", $r['status'], $a['status'], $r['program_name'], $r['location'], $a['facility_id'] ? ' #' . $a['facility_id'] : '');
    }
    $is = static function ($name, $status) use ($by) { return isset($by[$name]) && strpos($by[$name], $status) === 0; };
    // Pillars of Hope lists "Academy at Dundee Ranch (2000-2003)" among its
    // names; the record of that name wins. "Youth Rehabilitation and
    // Treatment Center" alone is Kearney's name, not Geneva's.
    foreach (array('youth facility' => 'vague', 'Group Home' => 'vague', 'Dundee Ranch' => 'already #14109', 'Ivy Ridge' => 'already',
            'Dundee Ranch Academy' => 'already #14109', 'Five Oaks Achievement Center' => 'old',
            'Youth Rehabilitation and Treatment Center (YRTC)' => 'already #100619',
            'Youth Rehabilitation and Treatment Center in Geneva' => 'already #100619') as $name => $want) {
        if (isset($by[$name])) $check("\"$name\" now $want", $is($name, $want), $by[$name]);
    }
    foreach (array('Bay County boot camp' => '#9632', 'Eckerd wilderness camp in Ocala' => '#11165', 'Copper Lake youth prison' => '#10370',
            'juvenile boot camps' => '#11207', 'Gulf Coast Youth Academy' => '#11116', 'Charter Behavioral Health Systems' => '#',
            'Okaloosa Youth Development Center' => '#11120',
            'Embark Behavioral Health (formerly Shelterwood Academy)' => '#10433') as $name => $wrong) {
        if (isset($by[$name])) $check("\"$name\" is not matched to $wrong", strpos($by[$name], $wrong) === false, $by[$name]);
    }
    if (isset($by['Sequel'])) $check('"Sequel" in Madison, Alabama is Sequel TSI Madison', $is('Sequel', 'already #100076'), $by['Sequel']);
    // A company name told five times (2026-10-21: a volunteer confirmed CEDU five times).
    $repeats = array();
    foreach ($before as $r) {
        $a = $after[(int) $r['id']];
        if (in_array($a['status'], kop_closure_open_statuses(), true)) {
            $k = kop_closure_same_name_key($r['program_name']) . '|' . $a['facility_id'];
            $repeats[$k] = ($repeats[$k] ?? 0) + 1;
        }
    }
    $cedu = $repeats['cedu|'] ?? 0;
    $check('CEDU waits once at most', $cedu <= 1, "$cedu waiting");
    $okaloosa = 0;
    foreach ($before as $r) {
        if ($r['program_name'] === 'Okaloosa Youth Development Center' && in_array($after[(int) $r['id']]['status'], kop_closure_open_statuses(), true)) $okaloosa++;
    }
    $check('a name matched to a record keeps one card, its unmatched twin goes', $okaloosa <= 1, "$okaloosa waiting");
    $waiting = 0;
    $was = array();
    foreach ($before as $r) $was[(int) $r['id']] = true;
    foreach ($after as $id => $a) {
        if (!in_array($a['status'], kop_closure_open_statuses(), true)) continue;
        $waiting++;
        if (getenv('KOP_SHOW') && !isset($was[$id])) printf("  newly waiting: #%d %s%s\n", $id, $a['status'], $a['facility_id'] ? ' #' . $a['facility_id'] : '');
    }
    $check('the queue shrank', $waiting < count($before), "$waiting left of " . count($before));
}

echo $failures ? "\n$failures FAILED\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
